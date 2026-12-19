<?php

namespace Tests\Feature;

use App\Models\CashAccount;
use App\Models\Category;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(\App\Models\User::factory()->create());
    }

    private function makeProduct(array $attrs = []): Product
    {
        $category = Category::query()->firstOrCreate(['category_name' => 'General'], ['category_code' => 'GEN']);
        $unit = Unit::query()->firstOrCreate(['unit_name' => 'Pieces'], ['short_name' => 'PCS']);

        $product = Product::create(array_merge([
            'product_name' => 'Test Product',
            'sku' => 'TP-'.uniqid(),
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'purchase_price' => 10,
            'sale_price' => 20,
            'opening_stock' => 100,
            'minimum_stock' => 5,
            'status' => 'active',
        ], $attrs));

        ProductStock::updateOrCreate(['product_id' => $product->id], ['quantity' => $attrs['stock'] ?? 100]);

        return $product;
    }

    private function makeParty(array $attrs = []): Party
    {
        return Party::create(array_merge([
            'party_code' => 'PTY-'.uniqid(),
            'party_name' => 'Test Customer',
            'party_type' => 'customer',
            'mobile' => '1234567890',
            'opening_receivable' => 0,
            'opening_payable' => 0,
            'status' => 'active',
        ], $attrs));
    }

    private function makeSale(Product $product, Party $party, string $date, float $qty, float $price, float $paid = 0, float $grandTotal = null, string $status = 'confirmed'): Sale
    {
        $total = $qty * $price;
        $grandTotal ??= $total;

        $sale = Sale::create([
            'invoice_number' => 'SAL-'.uniqid(),
            'party_id' => $party->id,
            'sale_date' => $date,
            'subtotal' => $total,
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'discount_amount' => 0,
            'grand_total' => $grandTotal,
            'paid_amount' => $paid,
            'due_amount' => $grandTotal - $paid,
            'payment_status' => $paid >= $grandTotal ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid'),
            'status' => $status,
        ]);

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => $qty,
            'sale_price' => $price,
            'discount' => 0,
            'total' => $total,
        ]);

        return $sale;
    }

    /* ------------------------------------------------------------------ */

    public function test_reports_dashboard_renders(): void
    {
        $this->get(route('reports.index'))->assertStatus(200);
    }

    public function test_all_report_pages_render_with_empty_states(): void
    {
        $keys = [
            'sales-daily','sales-monthly','sales-date-wise','sales-product-wise','sales-category-wise','sales-customer-wise','sales-invoice','sales-payment-status',
            'purchases-daily','purchases-monthly','purchases-date-wise','purchases-product-wise','purchases-category-wise','purchases-supplier-wise','purchases-invoice','purchases-payment-status',
            'stock-current','stock-valuation','stock-in','stock-out','stock-movements','stock-low','stock-out-of-stock','stock-category-wise',
            'customer-ledger','supplier-ledger','customer-receivable','supplier-payable','party-outstanding','party-transactions',
            'cash-book','bank-book','payments-received','payments-paid','payment-method','account-wise-balance','daily-cash-flow','profit-and-loss',
        ];

        foreach ($keys as $key) {
            $this->get(route('reports.show', $key))->assertStatus(200, "Report [$key] failed to render");
        }
    }

    public function test_invalid_period_is_rejected(): void
    {
        $this->get(route('reports.index', ['period' => 'today']))->assertStatus(200);
        $this->withoutExceptionHandling();
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->get(route('reports.index', ['from' => '2026-01-10', 'to' => '2026-01-01']));
    }

    public function test_invalid_date_format_is_rejected(): void
    {
        $this->withoutExceptionHandling();
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->get(route('reports.index', ['from' => 'not-a-date', 'to' => '2026-01-01']));
    }

    public function test_sales_totals_and_date_filtering(): void
    {
        $product = $this->makeProduct();
        $party = $this->makeParty();
        $this->makeSale($product, $party, '2026-12-01', 2, 20); // 40
        $this->makeSale($product, $party, '2026-12-15', 1, 20); // 20
        $this->makeSale($product, $party, '2025-12-01', 5, 20); // 100, other year
        $this->makeSale($product, $party, '2026-12-03', 1, 20, 0, 20, 'cancelled'); // cancelled excluded

        // This Month (2026-12) scope test via explicit custom range
        $res = app(\App\Services\ReportingService::class)->salesTotals('2026-12-01', '2026-12-31');
        $this->assertSame(60.0, $res['grand_total']);
        $this->assertSame(2, $res['count']);
    }

    public function test_daily_and_monthly_sales_grouping(): void
    {
        $product = $this->makeProduct();
        $party = $this->makeParty();
        $this->makeSale($product, $party, '2026-12-01', 1, 20);
        $this->makeSale($product, $party, '2026-12-01', 1, 20);
        $this->makeSale($product, $party, '2026-12-02', 1, 20);
        $this->makeSale($product, $party, '2026-11-15', 1, 20);

        $svc = app(\App\Services\ReportingService::class);
        $f = ['from' => '2026-11-01', 'to' => '2026-12-31'];

        $daily = $svc->salesDaily($f);
        $this->assertCount(3, $daily['rows']); // 3 distinct days

        $monthly = $svc->salesMonthly($f);
        $this->assertCount(2, $monthly['rows']); // 2 months
        // 2026-12 has 3 invoices
        $dec = collect($monthly['rows'])->firstWhere('key', '2026-12');
        $this->assertSame(3, $dec['count']);
    }

    public function test_product_wise_and_category_wise_sales(): void
    {
        $product = $this->makeProduct(['product_name' => 'Apple', 'sale_price' => 10]);
        $party = $this->makeParty();
        $this->makeSale($product, $party, '2026-12-01', 3, 10);

        $svc = app(\App\Services\ReportingService::class);
        $pw = $svc->salesProductWise(['from' => '2026-12-01', 'to' => '2026-12-31']);
        $this->assertSame(3.0, $pw['rows'][0]['quantity']);
        $this->assertSame(30.0, $pw['rows'][0]['grand_total']);

        $cw = $svc->salesCategoryWise(['from' => '2026-12-01', 'to' => '2026-12-31']);
        $this->assertSame(30.0, $cw['rows'][0]['grand_total']);
    }

    public function test_customer_wise_sales(): void
    {
        $product = $this->makeProduct();
        $p1 = $this->makeParty(['party_name' => 'Alice']);
        $p2 = $this->makeParty(['party_name' => 'Bob']);
        $this->makeSale($product, $p1, '2026-12-01', 1, 50);
        $this->makeSale($product, $p2, '2026-12-01', 1, 10);

        $cw = app(\App\Services\ReportingService::class)->salesCustomerWise(['from' => '2026-12-01', 'to' => '2026-12-31']);
        $names = collect($cw['rows'])->pluck('name');
        $this->assertTrue($names->contains('Alice'));
        $this->assertTrue($names->contains('Bob'));
        $this->assertSame(50.0, collect($cw['rows'])->firstWhere('name', 'Alice')['grand_total']);
    }

    public function test_party_outstanding_not_double_counted(): void
    {
        $product = $this->makeProduct();
        $party = $this->makeParty(['party_name' => 'Carol', 'opening_receivable' => 100]);
        $sale = $this->makeSale($product, $party, '2026-12-01', 1, 100); // due 100
        // partial payment reduces invoice due AND shouldn't be added separately
        $sale->update(['paid_amount' => 30, 'due_amount' => 70, 'payment_status' => 'partial']);
        SalePayment::create(['sale_id' => $sale->id, 'party_id' => $party->id, 'amount' => 30, 'payment_date' => '2026-12-02', 'method' => 'cash', 'transaction_number' => 'RCP-X', 'status' => 'completed']);

        $svc = app(\App\Services\ReportingService::class);
        $report = $svc->partyOutstandingReport(['from' => null, 'to' => null]);
        $row = collect($report['rows'])->firstWhere('name', 'Carol');

        // opening 100 + invoice due 70 = 170 (payment not counted twice)
        $this->assertSame(170.0, $row['receivable']);
    }

    public function test_stock_reports_against_actual_stock(): void
    {
        $product = $this->makeProduct(['stock' => 3, 'minimum_stock' => 5, 'purchase_price' => 10]);
        $out = $this->makeProduct(['product_name' => 'ZeroItem', 'stock' => 0, 'sku' => 'ZERO', 'purchase_price' => 4]);

        $svc = app(\App\Services\ReportingService::class);

        $snap = $svc->stockSnapshot(null);
        $this->assertSame(2, $snap['products']);
        $this->assertSame(1, $snap['low']);   // product qty3 <= min5
        $this->assertSame(1, $snap['out']);   // product qty0

        $current = $svc->stockCurrent(['from' => null, 'to' => null, 'search' => '', 'category_id' => null], 1, 15);
        $this->assertCount(2, $current['all_rows']);
        $tp = collect($current['all_rows'])->firstWhere('sku', $product->sku);
        $this->assertSame(30.0, $tp['value']); // 3 * 10 weighted average, not sale price
    }

    public function test_stock_valuation_uses_weighted_average_not_sale_price(): void
    {
        $product = $this->makeProduct(['stock' => 10, 'purchase_price' => 5, 'sale_price' => 999]);

        $svc = app(\App\Services\StockValuationService::class);
        $value = $svc->stockValue($product);

        $this->assertSame(50.0, $value); // 10 * 5, never sale_price
    }

    public function test_cash_balance_against_payment_records(): void
    {
        $account = CashAccount::firstOrCreate(['account_name' => 'Cash'], ['account_type' => 'cash', 'opening_balance' => 0]);
        $account->opening_balance = 100;
        $account->save();
        $product = $this->makeProduct();
        $party = $this->makeParty();
        $sale = $this->makeSale($product, $party, '2026-12-01', 1, 100, 100);

        // payment recorded on sale + explicit account payment path
        SalePayment::create(['sale_id' => $sale->id, 'party_id' => $party->id, 'amount' => 50, 'payment_date' => '2026-12-01', 'method' => 'cash', 'account_id' => $account->id, 'transaction_number' => 'RCP-ACC', 'status' => 'completed']);

        $balance = app(\App\Services\CashAccountService::class)->balance($account->fresh());
        // opening 100 + 50 received = 150
        $this->assertSame(150.0, $balance);
    }

    public function test_profit_and_loss_structure_and_no_fake_profit(): void
    {
        $product = $this->makeProduct(['purchase_price' => 10, 'sale_price' => 20, 'opening_stock' => 100]);
        $party = $this->makeParty();
        $this->makeSale($product, $party, '2026-12-01', 10, 20); // revenue 200

        $pnl = app(\App\Services\ReportingService::class)->profitAndLoss('2026-12-01', '2026-12-31');

        $this->assertSame(200.0, $pnl['sales_revenue']);
        $this->assertSame(100.0, $pnl['cost_of_goods_sold']); // 10 * weighted avg 10
        $this->assertSame(100.0, $pnl['gross_profit']);
        $this->assertNotSame($pnl['sales_revenue'], $pnl['net_profit'], 'Sales revenue must not equal profit');
        $this->assertArrayHasKey('operating_expenses', $pnl);
        // incomplete flag present; expenses not tracked
        $this->assertTrue($pnl['incomplete']);
    }

    public function test_csv_export_matches_data(): void
    {
        $product = $this->makeProduct();
        $party = $this->makeParty(['party_name' => 'Export Co']);
        $this->makeSale($product, $party, '2026-12-01', 2, 50); // 100

        $res = $this->get(route('reports.export', ['report' => 'sales-invoice', 'from' => '2026-12-01', 'to' => '2026-12-31']));
        $res->assertStatus(200);
        $this->assertStringContainsString('text/csv', $res->headers->get('Content-Type'));
        $content = $res->getContent();
        $this->assertStringContainsString('Export Co', $content);
        $this->assertStringContainsString('100', $content);
    }

    public function test_empty_report_state(): void
    {
        $this->get(route('reports.show', 'sales-daily'))
            ->assertStatus(200)
            ->assertSee('No records');
    }

    public function test_period_presets(): void
    {
        $svc = app(\App\Services\ReportingService::class);
        foreach (['today','yesterday','this_week','this_month','last_month','this_year'] as $p) {
            $r = $svc->resolveRange(['period' => $p]);
            $this->assertNotNull($r['from']);
            $this->assertNotNull($r['to']);
            $this->assertSame($p, $r['period']);
        }
        $custom = $svc->resolveRange(['from' => '2026-01-01', 'to' => '2026-01-31']);
        $this->assertSame('custom', $custom['period']);
        $this->assertSame('2026-01-01', $custom['from']);
    }

    public function test_new_cleaning_packing_payment_dues_and_todo_reports_render_and_export(): void
    {
        $raw = $this->makeProduct(['product_name' => 'Raw Grain', 'stock' => 100]);
        $cleaned = $this->makeProduct(['product_name' => 'Cleaned Grain', 'stock' => 0]);
        $curancet = $this->makeProduct(['product_name' => 'Grain Curancet', 'stock' => 0]);

        app(\App\Services\StockCleaningService::class)->process([
            'cleaning_date' => now()->toDateString(),
            'source_product_id' => $raw->id,
            'input_quantity' => 50,
            'cleaned_product_id' => $cleaned->id,
            'cleaned_quantity' => 42,
            'byproduct_product_id' => $curancet->id,
            'byproduct_quantity' => 6,
            'packing_mode' => 'bag',
            'bag_weight' => 20,
        ], null);

        $party = $this->makeParty(['party_name' => 'Due Party']);
        $sale = $this->makeSale($cleaned, $party, now()->toDateString(), 1, 200, 0);
        $sale->update(['due_date' => now()->addDays(2)->toDateString(), 'credit_days' => 2]);

        \App\Models\Todo::create([
            'title' => 'Verify report task',
            'due_date' => now()->toDateString(),
            'priority' => 'high',
            'is_completed' => false,
        ]);

        $this->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Stock Cleaning &amp; Yield Report', false)
            ->assertSee('Bag &amp; Loose Packing Report', false)
            ->assertSee('Payment Dues &amp; Upcoming Report', false)
            ->assertSee('To-Do &amp; Follow-up Tasks Report', false);

        $this->get(route('reports.show', 'stock-cleaning'))
            ->assertOk()
            ->assertSee('Raw Grain')
            ->assertSee('Cleaned Grain')
            ->assertSee('Grain Curancet');

        $this->get(route('reports.show', 'stock-packing'))
            ->assertOk()
            ->assertSee('Cleaned Grain')
            ->assertSee('Bag');

        $this->get(route('reports.show', 'payment-dues'))
            ->assertOk()
            ->assertSee('Due Party')
            ->assertSee($sale->invoice_number);

        $this->get(route('reports.show', 'todo-tasks'))
            ->assertOk()
            ->assertSee('Verify report task');

        $this->get(route('reports.show', 'item-stock-summary'))
            ->assertOk()
            ->assertSee('Cleaned Grain')
            ->assertSee('Item Stock Report');

        $this->get(route('reports.show', 'warehouse-stock'))
            ->assertOk()
            ->assertSee('Warehouse-wise Stock Report');

        $this->get(route('reports.show', 'cheque-report'))
            ->assertOk()
            ->assertSee('Cheque Management Report');

        $this->get(route('reports.export', ['report' => 'stock-cleaning']))
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    }
}
