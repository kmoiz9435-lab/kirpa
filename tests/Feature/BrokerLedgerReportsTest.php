<?php

namespace Tests\Feature;

use App\Models\Broker;
use App\Models\CashAccount;
use App\Models\Category;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Services\BrokerLedgerService;
use App\Services\BrokerPaymentService;
use App\Services\ReportingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BrokerLedgerReportsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    public function test_broker_ledger_statement_pnl_and_reports_have_no_double_counting(): void
    {
        $cash = CashAccount::firstOrCreate(['account_name' => 'Cash'], ['account_type' => 'cash', 'opening_balance' => 0]);
        $cash->update(['opening_balance' => 2000]);

        $category = Category::firstOrCreate(['category_name' => 'Grains'], ['category_code' => 'GR']);
        $unit = Unit::firstOrCreate(['short_name' => 'KG'], ['unit_name' => 'Kilogram']);
        $product = Product::create([
            'product_name' => 'Basmati Rice',
            'sku' => 'RICE-100',
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'purchase_price' => 100,
            'sale_price' => 200,
            'opening_stock' => 50,
            'minimum_stock' => 5,
            'status' => Product::STATUS_ACTIVE,
        ]);
        ProductStock::create(['product_id' => $product->id, 'quantity' => 50]);
        StockMovement::create([
            'product_id' => $product->id, 'type' => StockMovement::TYPE_OPENING,
            'quantity' => 50, 'balance_after' => 50,
        ]);

        $customer = Party::create([
            'party_code' => Party::generateCode(),
            'party_name' => 'Metro Mart',
            'party_type' => Party::TYPE_CUSTOMER,
            'mobile' => '03001231231',
            'status' => Party::STATUS_ACTIVE,
        ]);

        $broker = Broker::create([
            'broker_code' => Broker::generateCode(),
            'broker_name' => 'Rashid Broker',
            'mobile' => '03009879879',
            'applicable_on' => Broker::APPLICABLE_BOTH,
            'commission_type' => Broker::COMMISSION_PERCENT,
            'default_commission_rate' => 5,
            'opening_payable' => 100,
            'status' => Broker::STATUS_ACTIVE,
        ]);

        // Sale of 10 * 200 = 2000 (COGS = 1000, Gross Profit = 1000), 5% broker commission = 100
        $this->post(route('sales.store'), [
            'party_id' => $customer->id,
            'broker_id' => $broker->id,
            'broker_commission_type' => 'percent',
            'broker_commission_rate' => 5,
            'sale_date' => '2026-12-02',
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'items' => [['product_id' => $product->id, 'quantity' => 10, 'sale_price' => 200, 'discount' => 0]],
        ])->assertSessionHasNoErrors();

        $comm = $broker->commissions()->firstOrFail();

        // Pay 80 against commission
        app(BrokerPaymentService::class)->pay([
            'broker_id' => $broker->id,
            'payment_date' => '2026-12-03',
            'amount' => 80,
            'method' => 'cash',
            'account_id' => $cash->id,
            'allocations' => [$comm->id => 80],
        ], null);

        // Manual ledger adjustment +30
        $this->post(route('brokers.ledger.adjust.store', $broker), [
            'direction' => 'increase',
            'amount' => 30,
            'adjustment_date' => '2026-12-04',
            'reason' => 'Special incentive',
        ])->assertSessionHasNoErrors();

        // Payable = 100 opening + 100 comm + 30 adj - 80 paid = 150
        $summary = app(BrokerLedgerService::class)->summary($broker->fresh());
        $this->assertSame(150.0, $summary['current_payable']);

        // P&L: revenue 2000, COGS 1000, gross 1000, operating expenses 0, broker commissions 130 (100 + 30), net profit 870 (no double counting of 4200!)
        $pnl = app(ReportingService::class)->profitAndLoss('2026-12-01', '2026-12-31');
        $this->assertSame(1000.0, $pnl['gross_profit']);
        $this->assertSame(0.0, $pnl['operating_expenses']);
        $this->assertSame(130.0, $pnl['broker_commissions']);
        $this->assertSame(870.0, $pnl['net_profit']);

        // Cash Book reflects 80 broker payout
        $cashBook = app(ReportingService::class)->cashBook(['from' => '2026-12-01', 'to' => '2026-12-31'], 1, 15);
        $this->assertSame(80.0, $cashBook['summary']['out']);
        $this->assertSame(1920.0, $cashBook['summary']['closing']);

        // Ledger, statement, CSV export, and all 4 Broker reports
        $this->get(route('brokers.ledger.show', $broker))->assertOk()->assertSee('Rashid Broker');
        $this->get(route('brokers.ledger.statement', $broker))->assertOk()->assertSee('Broker Statement');

        $csvRes = $this->get(route('brokers.ledger.export', $broker));
        $csvRes->assertOk();
        $this->assertStringContainsString('Special incentive', $csvRes->streamedContent());

        foreach (['broker-summary', 'broker-commissions', 'broker-payments'] as $report) {
            $this->get(route('reports.show', ['report' => $report, 'from' => '2026-12-01', 'to' => '2026-12-31']))
                ->assertOk()
                ->assertSee('Rashid Broker');

            $this->get(route('reports.export', ['report' => $report, 'from' => '2026-12-01', 'to' => '2026-12-31']))
                ->assertOk();
        }

        $this->get(route('reports.show', ['report' => 'broker-ledger', 'broker_id' => $broker->id]))
            ->assertOk()
            ->assertSee('Special incentive');
    }
}
