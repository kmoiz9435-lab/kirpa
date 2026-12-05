<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\StockAdjustment;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Services\StockLedgerService;
use App\Services\StockValuationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StockManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(\App\Models\User::factory()->create());
    }

    private function product(string $name, float $opening = 0, float $price = 20): Product
    {
        $product = Product::create([
            'product_name' => $name,
            'sku' => strtoupper(str_replace(' ', '-', $name)).'-SKU',
            'category_id' => Category::query()->value('id'),
            'unit_id' => Unit::query()->value('id'),
            'purchase_price' => $price,
            'sale_price' => $price + 10,
            'opening_stock' => $opening,
            'minimum_stock' => 5,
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

    private function party(string $type, string $name): Party
    {
        return Party::create([
            'party_code' => Party::generateCode(),
            'party_name' => $name,
            'party_type' => $type,
            'mobile' => '+971 50 '.rand(100, 999).' '.rand(1000, 9999),
            'status' => Party::STATUS_ACTIVE,
        ]);
    }

    private function purchase(Party $supplier, Product $product, float $qty, float $price): Purchase
    {
        $this->post(route('purchases.store'), [
            'party_id' => $supplier->id,
            'purchase_date' => '2026-12-01',
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => $qty,
                'purchase_price' => $price,
                'discount' => 0,
            ]],
        ])->assertSessionHasNoErrors();

        return Purchase::latest('id')->firstOrFail();
    }

    private function sale(Party $customer, Product $product, float $qty, float $price)
    {
        return $this->post(route('sales.store'), [
            'party_id' => $customer->id,
            'sale_date' => '2026-12-02',
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => $qty,
                'sale_price' => $price,
                'discount' => 0,
            ]],
        ]);
    }

    public function test_opening_stock_is_recorded_and_reconciles(): void
    {
        $product = $this->product('Opening Product', 15, 10);

        $this->assertSame('15.000', (string) $product->stock->fresh()->quantity);
        $this->assertSame(1, StockMovement::query()->where('product_id', $product->id)->count());

        $row = app(StockLedgerService::class)->reconciliation($product->id)->first();
        $this->assertTrue($row['consistent']);
        $this->assertSame(15.0, $row['expected']);
        $this->assertSame(15.0, $row['actual']);
    }

    public function test_purchase_increases_stock_with_one_movement(): void
    {
        $product = $this->product('Purchase Stock Product', 10, 20);
        $supplier = $this->party(Party::TYPE_SUPPLIER, 'Audit Supplier');

        $this->purchase($supplier, $product, 6, 22);

        $this->assertSame('16.000', (string) $product->stock->fresh()->quantity);
        $movement = StockMovement::query()->where('product_id', $product->id)
            ->where('reference_type', 'purchase_item')->firstOrFail();
        $this->assertSame('6.000', (string) $movement->quantity);
        $this->assertSame('16.000', (string) $movement->balance_after);

        $row = app(StockLedgerService::class)->reconciliation($product->id)->first();
        $this->assertTrue($row['consistent']);
    }

    public function test_sale_decreases_stock_and_prevents_overselling(): void
    {
        $product = $this->product('Sale Stock Product', 10, 30);
        $customer = $this->party(Party::TYPE_CUSTOMER, 'Audit Customer');

        $this->sale($customer, $product, 6, 30)->assertSessionHasNoErrors();
        $this->assertSame('4.000', (string) $product->stock->fresh()->quantity);

        $movement = StockMovement::query()->where('product_id', $product->id)
            ->where('reference_type', 'sale_item')->firstOrFail();
        $this->assertSame('-6.000', (string) $movement->quantity);
        $this->assertSame('4.000', (string) $movement->balance_after);

        $this->sale($customer, $product, 6, 30)->assertSessionHasErrors('items');
        $this->assertSame('4.000', (string) $product->stock->fresh()->quantity);
        $this->assertSame(1, StockMovement::query()->where('product_id', $product->id)
            ->where('reference_type', 'sale_item')->count());
    }

    public function test_purchase_cancellation_reverses_stock_once(): void
    {
        $product = $this->product('Cancel Purchase Product', 5, 10);
        $supplier = $this->party(Party::TYPE_SUPPLIER, 'Cancel Supplier');
        $purchase = $this->purchase($supplier, $product, 8, 10);

        $this->assertSame('13.000', (string) $product->stock->fresh()->quantity);

        $this->post(route('purchases.cancel', $purchase))->assertSessionHas('success');
        $this->assertSame('5.000', (string) $product->stock->fresh()->quantity);

        $this->post(route('purchases.cancel', $purchase))->assertSessionHas('error');
        $this->assertSame('5.000', (string) $product->stock->fresh()->quantity);
        $this->assertSame(1, StockMovement::query()->where('product_id', $product->id)
            ->where('reference_type', 'purchase_reversal')->count());

        $row = app(StockLedgerService::class)->reconciliation($product->id)->first();
        $this->assertTrue($row['consistent']);
    }

    public function test_sale_cancellation_restores_stock_once(): void
    {
        $product = $this->product('Cancel Sale Product', 20, 15);
        $customer = $this->party(Party::TYPE_CUSTOMER, 'Cancel Customer');
        $this->sale($customer, $product, 7, 15)->assertSessionHasNoErrors();
        $sale = Sale::firstOrFail();

        $this->assertSame('13.000', (string) $product->stock->fresh()->quantity);

        $this->post(route('sales.cancel', $sale))->assertSessionHas('success');
        $this->assertSame('20.000', (string) $product->stock->fresh()->quantity);

        $this->post(route('sales.cancel', $sale))->assertSessionHas('error');
        $this->assertSame(1, StockMovement::query()->where('product_id', $product->id)
            ->where('reference_type', 'sale_reversal')->count());
        $this->assertTrue(app(StockLedgerService::class)->reconciliation($product->id)->first()['consistent']);
    }

    public function test_purchase_edit_after_sale_stays_reconciled(): void
    {
        $product = $this->product('Edited Purchase Product', 0, 10);
        $supplier = $this->party(Party::TYPE_SUPPLIER, 'Edit Supplier');
        $customer = $this->party(Party::TYPE_CUSTOMER, 'Edit Customer');

        $purchase = $this->purchase($supplier, $product, 10, 10);
        $this->assertSame('10.000', (string) $product->stock->fresh()->quantity);

        // A later sale consumes part of the purchased stock.
        $this->sale($customer, $product, 8, 15)->assertSessionHasNoErrors();
        $this->assertSame('2.000', (string) $product->stock->fresh()->quantity);

        // Editing the purchase must not create an unmatched reversal movement.
        $this->put(route('purchases.update', $purchase), [
            'party_id' => $supplier->id,
            'purchase_date' => '2026-12-01',
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 9,
                'purchase_price' => 10,
                'discount' => 0,
            ]],
        ])->assertSessionHasNoErrors();

        $this->assertSame('1.000', (string) $product->stock->fresh()->quantity);
        $row = app(StockLedgerService::class)->reconciliation($product->id)->first();
        $this->assertTrue($row['consistent'], 'Expected 1.000, got '.$row['actual']);
    }

    public function test_adjustment_increase_and_decrease_are_audited(): void
    {
        $product = $this->product('Adjust Product', 10, 12);

        $this->post(route('stock.adjustments.store'), [
            'product_id' => $product->id,
            'adjustment_type' => 'increase',
            'quantity' => 5,
            'reason' => 'Physical count correction',
            'adjustment_date' => '2026-12-03',
            'remarks' => 'Found extra units',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $increase = StockAdjustment::firstOrFail();
        $this->assertSame('10.000', (string) $increase->previous_quantity);
        $this->assertSame('15.000', (string) $increase->new_quantity);
        $this->assertSame('15.000', (string) $product->stock->fresh()->quantity);

        $this->post(route('stock.adjustments.store'), [
            'product_id' => $product->id,
            'adjustment_type' => 'decrease',
            'quantity' => 4,
            'reason' => 'Damaged goods',
            'adjustment_date' => '2026-12-03',
        ])->assertSessionHasNoErrors();

        $decrease = StockAdjustment::latest('id')->firstOrFail();
        $this->assertSame('15.000', (string) $decrease->previous_quantity);
        $this->assertSame('11.000', (string) $decrease->new_quantity);
        $this->assertSame('11.000', (string) $product->stock->fresh()->quantity);

        $this->assertSame(2, StockMovement::query()->where('product_id', $product->id)
            ->where('type', StockMovement::TYPE_ADJUSTMENT)->count());
        $this->assertTrue(app(StockLedgerService::class)->reconciliation($product->id)->first()['consistent']);
    }

    public function test_adjustment_requires_reason_and_never_allows_negative_stock(): void
    {
        $product = $this->product('Adjust Validation Product', 3, 10);

        $this->post(route('stock.adjustments.store'), [
            'product_id' => $product->id,
            'adjustment_type' => 'increase',
            'quantity' => 2,
            'reason' => '',
            'adjustment_date' => '2026-12-03',
        ])->assertSessionHasErrors('reason');

        $this->post(route('stock.adjustments.store'), [
            'product_id' => $product->id,
            'adjustment_type' => 'decrease',
            'quantity' => 10,
            'reason' => 'Mistake',
            'adjustment_date' => '2026-12-03',
        ])->assertSessionHasErrors('quantity');

        $this->assertSame(0, StockAdjustment::count());
        $this->assertSame('3.000', (string) $product->stock->fresh()->quantity);
    }

    public function test_low_stock_and_out_of_stock_alerts_use_real_quantities(): void
    {
        $healthy = $this->product('Healthy Product', 20, 10);
        $low = $this->product('Low Product', 4, 10);
        $out = $this->product('Out Product', 0, 10);

        $ledger = app(StockLedgerService::class);
        $this->assertSame('in', $ledger->status($healthy));
        $this->assertSame('low', $ledger->status($low));
        $this->assertSame('out', $ledger->status($out));

        $counts = $ledger->counts();
        $this->assertSame(3, $counts['products']);
        $this->assertSame(1, $counts['low']);
        $this->assertSame(1, $counts['out']);

        $this->get(route('stock.current', ['status' => 'low']))
            ->assertSee('Low Product')->assertDontSee('Healthy Product');
        $this->get(route('stock.current', ['status' => 'out']))
            ->assertSee('Out Product')->assertDontSee('Healthy Product');
    }

    public function test_weighted_average_valuation_uses_purchase_rates_not_sale_price(): void
    {
        $product = $this->product('Valued Product', 10, 20); // opening value 200
        $supplier = $this->party(Party::TYPE_SUPPLIER, 'Value Supplier');

        $this->purchase($supplier, $product, 10, 30); // +300
        $this->purchase($supplier, $product, 10, 40); // +400

        // (200 + 300 + 400) / 30 = 30 average cost; 30 on hand -> 900 value.
        $valuation = app(StockValuationService::class);
        $this->assertSame(30.0, $valuation->averageCost($product));
        $this->assertSame(900.0, $valuation->stockValue($product));

        // Sale price (30) is never used: opening proxy was 20 and purchases 30/40.
        $customer = $this->party(Party::TYPE_CUSTOMER, 'Value Customer');
        $this->sale($customer, $product, 5, 99)->assertSessionHasNoErrors();

        $this->assertSame(30.0, $valuation->averageCost($product->fresh()));
        $this->assertSame(750.0, $valuation->stockValue($product->fresh()));
    }

    public function test_audit_command_reconciles_every_product(): void
    {
        $product = $this->product('Command Product', 8, 10);
        $supplier = $this->party(Party::TYPE_SUPPLIER, 'Command Supplier');
        $this->purchase($supplier, $product, 4, 10);

        $this->artisan('stock:audit')
            ->expectsOutputToContain('1 product(s) reconciled')
            ->assertExitCode(0);

        DB::table('stock_movements')->where('product_id', $product->id)->delete();

        $this->artisan('stock:audit')
            ->expectsOutputToContain('do not reconcile')
            ->assertExitCode(1);
    }

    public function test_stock_pages_render_with_real_data_and_assets(): void
    {
        $product = $this->product('Page Stock Product', 12, 15);

        $dashboard = $this->get(route('stock.dashboard'));
        $dashboard->assertOk();
        $dashboard->assertSee('assets/css/stock.css', false);
        $dashboard->assertSee('assets/js/stock.js', false);
        foreach (['Total Products', 'Total Stock Units', 'Total Stock Value', 'Low Stock Products', 'Out of Stock Products', "Today's Stock In", "Today's Stock Out"] as $card) {
            $dashboard->assertSee($card);
        }

        $this->get(route('stock.current'))->assertOk()->assertSee('Page Stock Product');
        $this->get(route('stock.movements'))->assertOk()->assertSee('Opening Stock');
        $this->get(route('stock.valuation'))->assertOk()->assertSee('Weighted average');
        $this->get(route('stock.products.show', $product))->assertOk()->assertSee('Consistency Audit');
        $this->get(route('stock.adjustments.index'))->assertOk();
        $this->get(route('stock.adjustments.create'))->assertOk();
    }

    public function test_unauthorized_access_is_blocked_when_public_workspace_is_disabled(): void
    {
        auth()->logout();
        $this->get(route('stock.dashboard'))->assertRedirect(route('login'));
        $this->get(route('stock.current'))->assertRedirect(route('login'));
        $product = $this->product('Protected Product', 5, 10);
        $this->post(route('stock.adjustments.store'), [
            'product_id' => $product->id,
            'adjustment_type' => 'increase',
            'quantity' => 1,
            'reason' => 'Test',
            'adjustment_date' => '2026-12-03',
        ])->assertRedirect(route('login'));

        $user = User::create([
            'name' => 'Admin',
            'email' => 'stock-admin@example.test',
            'password' => bcrypt('secret123'),
        ]);

        $this->actingAs($user)->get(route('stock.dashboard'))->assertOk();
    }

    public function test_stock_css_has_responsive_breakpoints(): void
    {
        $css = (string) file_get_contents(public_path('assets/css/stock.css'));

        $this->assertStringContainsString('@media (max-width: 767px)', $css);
        $this->assertStringContainsString('@media (max-width: 575px)', $css);
        $this->assertStringContainsString('.stock-table', $css);
    }
}
