<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Services\PaymentReminderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentReminderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    private function party(string $name, string $type): Party
    {
        return Party::create([
            'party_code' => Party::generateCode(),
            'party_name' => $name,
            'party_type' => $type,
            'mobile' => '03001234567',
            'status' => Party::STATUS_ACTIVE,
        ]);
    }

    private function product(string $name, float $opening = 20, float $purchasePrice = 100, float $salePrice = 150): Product
    {
        $product = Product::create([
            'product_name' => $name,
            'sku' => strtoupper(str_replace(' ', '-', $name)).'-'.uniqid(),
            'category_id' => Category::query()->value('id'),
            'unit_id' => Unit::query()->where('short_name', 'KG')->value('id') ?: Unit::query()->value('id'),
            'purchase_price' => $purchasePrice,
            'sale_price' => $salePrice,
            'opening_stock' => $opening,
            'minimum_stock' => 0,
            'status' => Product::STATUS_ACTIVE,
        ]);

        ProductStock::create(['product_id' => $product->id, 'quantity' => $opening]);
        StockMovement::create([
            'product_id' => $product->id,
            'type' => StockMovement::TYPE_OPENING,
            'quantity' => $opening,
            'balance_after' => $opening,
        ]);

        return $product;
    }

    public function test_purchase_and_sale_calculate_due_date_from_credit_days_and_surface_notifications(): void
    {
        $supplier = $this->party('Reminder Supplier', Party::TYPE_SUPPLIER);
        $customer = $this->party('Reminder Customer', Party::TYPE_CUSTOMER);
        $product = $this->product('Credit Rice', 50, 100, 150);

        $pastPurchaseDate = now()->subDays(10)->toDateString();
        $expectedOverduePurchaseDue = now()->subDays(3)->toDateString(); // 10 days ago + 7 credit days = 3 days overdue

        $this->post(route('purchases.store'), [
            'party_id' => $supplier->id,
            'purchase_date' => $pastPurchaseDate,
            'credit_days' => 7,
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 2,
                'purchase_price' => 100,
                'discount' => 0,
            ]],
        ])->assertSessionHasNoErrors();

        $purchase = Purchase::firstOrFail();
        $this->assertSame(7, $purchase->credit_days);
        $this->assertSame($expectedOverduePurchaseDue, $purchase->due_date?->toDateString());

        // Create a sale due today (credit_days = 0)
        $today = now()->toDateString();
        $this->post(route('sales.store'), [
            'party_id' => $customer->id,
            'sale_date' => $today,
            'credit_days' => 0,
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 2,
                'sale_price' => 150,
                'discount' => 0,
            ]],
        ])->assertSessionHasNoErrors();

        $sale = Sale::firstOrFail();
        $this->assertSame(0, $sale->credit_days);
        $this->assertSame($today, $sale->due_date?->toDateString());

        $summary = app(PaymentReminderService::class)->dueReminders();
        $this->assertSame(2, $summary['total_count']);
        $this->assertSame(1, $summary['overdue_count']);
        $this->assertSame(1, $summary['due_today_count']);
        $this->assertSame(200.0, $summary['payable_total']);
        $this->assertSame(300.0, $summary['receivable_total']);

        // Topbar and dashboard both show payment notifications and amount alerts
        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Payment Reminders')
            ->assertSee('Pay 200.00 to Reminder Supplier ('.$purchase->invoice_number.')')
            ->assertSee('Collect 300.00 from Reminder Customer ('.$sale->invoice_number.')')
            ->assertSee('Overdue 3d')
            ->assertSee('Due Today')
            ->assertSee('nav-badge nav-badge--danger', false)
            ->assertSee('<span class="nav-badge nav-badge--danger">2</span>', false);

        // Purchase show displays schedule & Pay now prefill link works
        $this->get(route('purchases.show', $purchase))
            ->assertOk()
            ->assertSee('7 credit days')
            ->assertSee('Overdue 3d')
            ->assertSee('Pay now');

        $this->get(route('payments.outgoing.create', ['party_id' => $supplier->id, 'amount' => '200.00']))
            ->assertOk()
            ->assertSee('value="'.$supplier->id.'" selected', false)
            ->assertSee('value="200.00"', false);
    }

    public function test_explicit_due_date_computes_credit_days_and_paid_or_far_future_invoices_do_not_alert(): void
    {
        $supplier = $this->party('Future Supplier', Party::TYPE_SUPPLIER);
        $product = $this->product('Paid Wheat', 20, 100, 140);

        $invoiceDate = now()->toDateString();
        $farDue = now()->addDays(20)->toDateString();

        // Unpaid invoice due in 20 days -> stored accurately, outside 7-day notification horizon
        $this->post(route('purchases.store'), [
            'party_id' => $supplier->id,
            'purchase_date' => $invoiceDate,
            'due_date' => $farDue,
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 1,
                'purchase_price' => 100,
                'discount' => 0,
            ]],
        ])->assertSessionHasNoErrors();

        $futurePurchase = Purchase::firstOrFail();
        $this->assertSame(20, $futurePurchase->credit_days);
        $this->assertSame($farDue, $futurePurchase->due_date?->toDateString());

        // Paid invoice due today -> settled, no notification
        $this->post(route('purchases.store'), [
            'party_id' => $supplier->id,
            'purchase_date' => $invoiceDate,
            'credit_days' => 0,
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 100,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 1,
                'purchase_price' => 100,
                'discount' => 0,
            ]],
        ])->assertSessionHasNoErrors();

        $summary = app(PaymentReminderService::class)->dueReminders();
        $this->assertSame(0, $summary['total_count']);

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('No pending payment reminders')
            ->assertDontSee('nav-badge--danger', false);
    }

    public function test_upcoming_payment_dues_also_trigger_sidebar_red_alert(): void
    {
        $customer = $this->party('Upcoming Customer', Party::TYPE_CUSTOMER);
        $product = $this->product('Upcoming Rice', 20, 100, 150);

        $this->post(route('sales.store'), [
            'party_id' => $customer->id,
            'sale_date' => now()->toDateString(),
            'credit_days' => 3,
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 1,
                'sale_price' => 150,
                'discount' => 0,
            ]],
        ])->assertSessionHasNoErrors();

        $this->get(route('payments.dashboard'))
            ->assertOk()
            ->assertSee('has-alert', false)
            ->assertSee('<span class="nav-badge nav-badge--danger">1</span>', false)
            ->assertSee('Due &amp; Upcoming Payments', false)
            ->assertSee('Upcoming Customer')
            ->assertSee('Due in 3d');

        $this->get(route('payments.dues'))
            ->assertOk()
            ->assertSee('Payment Reminders List')
            ->assertSee('Upcoming Customer')
            ->assertSee('Due in 3d');

        $this->get(route('payments.dues', ['type' => 'payable']))
            ->assertOk()
            ->assertSee('0 matching invoice(s)')
            ->assertSee('No due or upcoming payment reminders match your filters.');
    }
}
