<?php

namespace Tests\Feature;

use App\Models\Broker;
use App\Models\BrokerCommission;
use App\Models\CashAccount;
use App\Models\Category;
use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Purchase;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Services\BrokerPaymentService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BrokerCommissionAccountingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        (new RolesAndPermissionsSeeder)->run();
        $admin = User::factory()->create([
            'role_id' => Role::where('slug', 'super-admin')->value('id'),
        ]);
        $this->actingAs($admin);
    }

    private function product(float $purchasePrice = 50, float $salePrice = 100): Product
    {
        $category = Category::firstOrCreate(['category_name' => 'Trade'], ['category_code' => 'TRD']);
        $unit = Unit::firstOrCreate(['unit_name' => 'Bag'], ['short_name' => 'BG']);

        $product = Product::create([
            'product_name' => 'Rice Bag '.uniqid(),
            'sku' => 'SKU-'.uniqid(),
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'purchase_price' => $purchasePrice,
            'sale_price' => $salePrice,
            'opening_stock' => 100,
            'minimum_stock' => 5,
            'status' => Product::STATUS_ACTIVE,
        ]);
        ProductStock::create(['product_id' => $product->id, 'quantity' => 100]);
        StockMovement::create([
            'product_id' => $product->id, 'type' => StockMovement::TYPE_OPENING,
            'quantity' => 100, 'balance_after' => 100,
        ]);

        return $product;
    }

    private function party(string $type = Party::TYPE_BOTH): Party
    {
        return Party::create([
            'party_code' => Party::generateCode(),
            'party_name' => 'Party '.uniqid(),
            'party_type' => $type,
            'mobile' => '03001112233',
            'status' => Party::STATUS_ACTIVE,
        ]);
    }

    private function broker(array $attrs = []): Broker
    {
        return Broker::create(array_merge([
            'broker_code' => Broker::generateCode(),
            'broker_name' => 'Broker '.uniqid(),
            'mobile' => '03009998877',
            'applicable_on' => Broker::APPLICABLE_BOTH,
            'commission_type' => Broker::COMMISSION_PERCENT,
            'default_commission_rate' => 5,
            'opening_payable' => 0,
            'status' => Broker::STATUS_ACTIVE,
        ], $attrs));
    }

    private function accountNet(string $code): float
    {
        $id = ChartOfAccount::where('code', $code)->value('id');
        $debit = (float) JournalLine::where('chart_account_id', $id)->sum('debit');
        $credit = (float) JournalLine::where('chart_account_id', $id)->sum('credit');

        return round($debit - $credit, 2);
    }

    public function test_sale_and_purchase_with_broker_commissions_post_balanced_journals(): void
    {
        $product = $this->product(50, 100);
        $party = $this->party();
        $broker = $this->broker(['commission_type' => Broker::COMMISSION_PERCENT, 'default_commission_rate' => 5]);

        // 1) Sale: 10 * 100 = 1000, 5% = 50 commission; customer due stays 1000
        $this->post(route('sales.store'), [
            'party_id' => $party->id,
            'broker_id' => $broker->id,
            'broker_commission_type' => 'percent',
            'broker_commission_rate' => 5,
            'sale_date' => '2026-12-02',
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'items' => [['product_id' => $product->id, 'quantity' => 10, 'sale_price' => 100, 'discount' => 0]],
        ])->assertSessionHasNoErrors();

        $sale = Sale::latest('id')->firstOrFail();
        $this->assertSame('1000.00', (string) $sale->grand_total);
        $this->assertSame('1000.00', (string) $sale->due_amount);
        $this->assertSame('50.00', (string) $sale->broker_commission_amount);

        $saleComm = $sale->brokerCommission()->firstOrFail();
        $this->assertSame('COM-00001', $saleComm->commission_number);
        $this->assertSame('50.00', (string) $saleComm->due_amount);
        $this->assertNotNull($saleComm->journal_entry_id);

        // 2) Purchase with per-unit commission: 20 units * 3 = 60
        $this->post(route('purchases.store'), [
            'party_id' => $party->id,
            'broker_id' => $broker->id,
            'broker_commission_type' => 'per_unit',
            'broker_commission_rate' => 3,
            'purchase_date' => '2026-12-03',
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'items' => [['product_id' => $product->id, 'quantity' => 20, 'purchase_price' => 50, 'discount' => 0]],
        ])->assertSessionHasNoErrors();

        $purchase = Purchase::latest('id')->firstOrFail();
        $this->assertSame('60.00', (string) $purchase->broker_commission_amount);

        // Expense (4200) = +110 debit; Payable (1310) = -110 (credit)
        $this->assertSame(110.0, $this->accountNet('4200'));
        $this->assertSame(-110.0, $this->accountNet('1310'));

        // Every journal posted is balanced
        foreach (JournalEntry::with('lines')->get() as $entry) {
            $this->assertSame(
                round((float) $entry->lines->sum('debit'), 2),
                round((float) $entry->lines->sum('credit'), 2)
            );
        }
    }

    public function test_broker_scope_is_validated_on_sales_and_purchases(): void
    {
        $product = $this->product();
        $party = $this->party();
        $salesOnly = $this->broker(['applicable_on' => Broker::APPLICABLE_SALES]);
        $purchasesOnly = $this->broker(['applicable_on' => Broker::APPLICABLE_PURCHASES]);

        $this->post(route('purchases.store'), [
            'party_id' => $party->id,
            'broker_id' => $salesOnly->id,
            'purchase_date' => '2026-12-02',
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'items' => [['product_id' => $product->id, 'quantity' => 2, 'purchase_price' => 50, 'discount' => 0]],
        ])->assertSessionHasErrors('broker_id');

        $this->post(route('sales.store'), [
            'party_id' => $party->id,
            'broker_id' => $purchasesOnly->id,
            'sale_date' => '2026-12-02',
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'items' => [['product_id' => $product->id, 'quantity' => 2, 'sale_price' => 100, 'discount' => 0]],
        ])->assertSessionHasErrors('broker_id');
    }

    public function test_editing_and_cancelling_sale_reverses_and_reposts_commission_without_double_counting(): void
    {
        $product = $this->product(50, 100);
        $party = $this->party();
        $broker = $this->broker();

        $this->post(route('sales.store'), [
            'party_id' => $party->id,
            'broker_id' => $broker->id,
            'broker_commission_type' => 'percent',
            'broker_commission_rate' => 5,
            'sale_date' => '2026-12-02',
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'items' => [['product_id' => $product->id, 'quantity' => 10, 'sale_price' => 100, 'discount' => 0]],
        ])->assertSessionHasNoErrors();

        $sale = Sale::latest('id')->firstOrFail();
        $this->assertSame(50.0, $this->accountNet('4200'));

        // Edit rate to fixed 75 -> reverses 50, posts 75 -> net 75
        $this->put(route('sales.update', $sale), [
            'party_id' => $party->id,
            'broker_id' => $broker->id,
            'broker_commission_type' => 'fixed',
            'broker_commission_rate' => 75,
            'sale_date' => '2026-12-02',
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'items' => [['product_id' => $product->id, 'quantity' => 10, 'sale_price' => 100, 'discount' => 0]],
        ])->assertSessionHasNoErrors();

        $comm = $sale->brokerCommission()->firstOrFail();
        $this->assertSame('75.00', (string) $comm->commission_amount);
        $this->assertSame(75.0, $this->accountNet('4200'));
        $this->assertSame(-75.0, $this->accountNet('1310'));

        // Cancel unpaid sale -> commission cancelled & accounting reversed to 0
        $this->post(route('sales.cancel', $sale))->assertSessionHasNoErrors();

        $comm->refresh();
        $this->assertSame(BrokerCommission::STATUS_CANCELLED, $comm->status);
        $this->assertSame('0.00', (string) $comm->due_amount);
        $this->assertSame(0.0, $this->accountNet('4200'));
        $this->assertSame(0.0, $this->accountNet('1310'));
    }

    public function test_paid_commission_blocks_invoice_cancellation_and_return_adjusts_unpaid_commission(): void
    {
        $product = $this->product(50, 100);
        $party = $this->party();
        $broker = $this->broker();
        $cash = CashAccount::firstOrCreate(['account_name' => 'Cash'], ['account_type' => 'cash', 'opening_balance' => 0]);
        $cash->update(['opening_balance' => 500]);

        $this->post(route('sales.store'), [
            'party_id' => $party->id,
            'broker_id' => $broker->id,
            'broker_commission_type' => 'percent',
            'broker_commission_rate' => 10,
            'sale_date' => '2026-12-02',
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'items' => [['product_id' => $product->id, 'quantity' => 10, 'sale_price' => 100, 'discount' => 0]],
        ])->assertSessionHasNoErrors();

        $sale = Sale::with('items')->latest('id')->firstOrFail();
        $comm = $sale->brokerCommission()->firstOrFail();
        $this->assertSame('100.00', (string) $comm->commission_amount);

        // Approve partial sales return of 400 -> net deal 600 -> commission drops to 60
        $this->post(route('sales-returns.store'), [
            'sale_id' => $sale->id,
            'return_date' => '2026-12-04',
            'reason' => 'Damaged',
            'settlement' => 'invoice_adjustment',
            'items' => [[
                'sale_item_id' => $sale->items->first()->id,
                'quantity' => 4,
                'condition' => 'good',
            ]],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $comm->refresh();
        $this->assertSame('60.00', (string) $comm->commission_amount);
        $this->assertSame('60.00', (string) $comm->due_amount);
        $this->assertSame(60.0, $this->accountNet('4200'));

        // Cancelling return restores commission to 100
        $return = SaleReturn::latest('id')->firstOrFail();
        $this->post(route('sales-returns.cancel', $return))->assertSessionHasNoErrors();
        $this->assertSame('100.00', (string) $comm->fresh()->commission_amount);
        $this->assertSame(100.0, $this->accountNet('4200'));

        // Pay commission, then cancelling sale must be blocked
        app(BrokerPaymentService::class)->pay([
            'broker_id' => $broker->id,
            'payment_date' => '2026-12-05',
            'amount' => 50,
            'method' => 'cash',
            'account_id' => $cash->id,
            'allocations' => [$comm->id => 50],
        ], null);

        $this->post(route('sales.cancel', $sale))->assertSessionHasErrors('broker_id');
        $this->assertSame(Sale::STATUS_CONFIRMED, $sale->fresh()->status);
    }

    public function test_manual_commission_create_and_cancel(): void
    {
        $broker = $this->broker();

        $this->post(route('brokers.commissions.store'), [
            'broker_id' => $broker->id,
            'commission_date' => '2026-12-05',
            'commission_type' => 'fixed',
            'deal_amount' => 5000,
            'deal_quantity' => 0,
            'commission_rate' => 250,
            'notes' => 'Special deal bonus',
        ])->assertSessionHasNoErrors();

        $comm = BrokerCommission::latest('id')->firstOrFail();
        $this->assertSame('250.00', (string) $comm->commission_amount);
        $this->assertSame(250.0, $this->accountNet('4200'));

        $this->post(route('brokers.commissions.cancel', $comm))->assertSessionHasNoErrors();
        $this->assertSame(BrokerCommission::STATUS_CANCELLED, $comm->fresh()->status);
        $this->assertSame(0.0, $this->accountNet('4200'));
    }
}
