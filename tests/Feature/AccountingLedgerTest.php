<?php

namespace Tests\Feature;

use App\Models\CashAccount;
use App\Models\Category;
use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\LedgerAdjustment;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Services\LedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountingLedgerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(\App\Models\User::factory()->create());
    }

    private function party(string $type, string $name, float $receivable = 0, float $payable = 0): Party
    {
        return Party::create([
            'party_code' => Party::generateCode(),
            'party_name' => $name,
            'party_type' => $type,
            'mobile' => '+971 50 '.rand(100, 999).' '.rand(1000, 9999),
            'opening_receivable' => $receivable,
            'opening_payable' => $payable,
            'status' => Party::STATUS_ACTIVE,
        ]);
    }

    private function product(): Product
    {
        $product = Product::create([
            'product_name' => 'Ledger Product',
            'sku' => 'LEDGER-SKU-'.rand(1000, 9999),
            'category_id' => Category::query()->value('id'),
            'unit_id' => Unit::query()->value('id'),
            'purchase_price' => 10,
            'sale_price' => 20,
            'opening_stock' => 100,
            'minimum_stock' => 0,
            'status' => Product::STATUS_ACTIVE,
        ]);
        ProductStock::create(['product_id' => $product->id, 'quantity' => 100]);
        StockMovement::create([
            'product_id' => $product->id, 'type' => StockMovement::TYPE_OPENING,
            'quantity' => 100, 'balance_after' => 100,
        ]);

        return $product;
    }

    private function sale(Party $customer, float $amount, string $date = '2026-12-01'): Sale
    {
        $product = $this->product();
        $this->post(route('sales.store'), [
            'party_id' => $customer->id,
            'sale_date' => $date,
            'discount_type' => 'fixed', 'discount_value' => 0, 'paid_amount' => 0,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => $amount / 20,
                'sale_price' => 20,
                'discount' => 0,
            ]],
        ])->assertSessionHasNoErrors();

        return Sale::latest('id')->firstOrFail();
    }

    private function purchase(Party $supplier, float $amount, string $date = '2026-12-01'): Purchase
    {
        $product = $this->product();
        $this->post(route('purchases.store'), [
            'party_id' => $supplier->id,
            'purchase_date' => $date,
            'discount_type' => 'fixed', 'discount_value' => 0, 'paid_amount' => 0,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => $amount / 10,
                'purchase_price' => 10,
                'discount' => 0,
            ]],
        ])->assertSessionHasNoErrors();

        return Purchase::latest('id')->firstOrFail();
    }

    private function receipt(Party $customer, Sale $invoice, float $amount, string $date = '2026-12-03'): void
    {
        $account = CashAccount::query()->where('account_name', 'Cash')->firstOrFail();
        $this->post(route('payments.receipts.store'), [
            'party_id' => $customer->id,
            'payment_date' => $date,
            'amount' => $amount,
            'method' => 'cash',
            'account_id' => $account->id,
            'reference' => 'LEDGER-RCP',
            'allocations' => [$invoice->id => $amount],
        ])->assertSessionHasNoErrors();
    }

    private function supplierPayment(Party $supplier, Purchase $invoice, float $amount): void
    {
        $account = CashAccount::create([
            'account_name' => 'Ledger Bank', 'account_type' => 'bank',
            'opening_balance' => 1000, 'status' => 'active',
        ]);
        $this->post(route('payments.outgoing.store'), [
            'party_id' => $supplier->id,
            'payment_date' => '2026-12-03',
            'amount' => $amount,
            'method' => 'bank_transfer',
            'account_id' => $account->id,
            'reference' => 'LEDGER-PAY',
            'allocations' => [$invoice->id => $amount],
        ])->assertSessionHasNoErrors();
    }

    private function ledger(): LedgerService
    {
        return app(LedgerService::class);
    }

    public function test_chart_of_accounts_defaults_exist(): void
    {
        foreach (['1000' => 'Cash', '1100' => 'Bank', '1200' => 'Accounts Receivable', '1300' => 'Accounts Payable', '2000' => 'Sales', '3000' => 'Purchases', '4000' => 'Expenses', '5000' => 'Capital'] as $code => $name) {
            $this->assertDatabaseHas('chart_of_accounts', ['code' => $code, 'name' => $name]);
        }
    }

    public function test_customer_opening_receivable_appears_once_in_ledger(): void
    {
        $customer = $this->party(Party::TYPE_CUSTOMER, 'Opening Customer', 500);

        $summary = $this->ledger()->summary($customer);
        $this->assertSame(500.0, $summary['current_receivable']);
        $this->assertSame(0.0, $summary['current_payable']);

        $rows = $this->ledger()->transactions($customer);
        $this->assertCount(1, $rows);
        $this->assertSame('opening', $rows[0]['type']);
        $this->assertSame(500.0, $rows[0]['debit']);
        $this->assertSame(500.0, $rows[0]['running_balance']);
    }

    public function test_supplier_opening_payable_appears_once_in_ledger(): void
    {
        $supplier = $this->party(Party::TYPE_SUPPLIER, 'Opening Supplier', 0, 300);

        $summary = $this->ledger()->summary($supplier);
        $this->assertSame(300.0, $summary['current_payable']);

        $rows = $this->ledger()->transactions($supplier);
        $this->assertCount(1, $rows);
        $this->assertSame(300.0, $rows[0]['credit']);
        $this->assertSame(300.0, $rows[0]['running_balance']);
    }

    public function test_credit_sale_and_receipt_running_balance_is_correct(): void
    {
        $customer = $this->party(Party::TYPE_CUSTOMER, 'Running Customer', 500);
        $sale = $this->sale($customer, 200);
        $this->receipt($customer, $sale, 120);

        $rows = $this->ledger()->transactions($customer);
        $this->assertCount(3, $rows);
        $this->assertSame([500.0, 700.0, 580.0], $rows->pluck('running_balance')->all());
        $this->assertSame(['opening', 'sale', 'receipt'], $rows->pluck('type')->all());

        $summary = $this->ledger()->summary($customer);
        $this->assertSame(120.0, $summary['total_received']);
        $this->assertSame(580.0, $summary['current_receivable']);
    }

    public function test_credit_purchase_and_supplier_payment_running_balance_is_correct(): void
    {
        $supplier = $this->party(Party::TYPE_SUPPLIER, 'Running Supplier', 0, 300);
        $purchase = $this->purchase($supplier, 200);
        $this->supplierPayment($supplier, $purchase, 50);

        $rows = $this->ledger()->transactions($supplier);
        $this->assertSame([300.0, 500.0, 450.0], $rows->pluck('running_balance')->all());
        $this->assertSame(['opening', 'purchase', 'payment'], $rows->pluck('type')->all());

        $summary = $this->ledger()->summary($supplier);
        $this->assertSame(50.0, $summary['total_paid']);
        $this->assertSame(450.0, $summary['current_payable']);
    }

    public function test_both_type_party_keeps_separate_books(): void
    {
        $party = $this->party(Party::TYPE_BOTH, 'Both Party', 100, 50);
        $sale = $this->sale($party, 200);
        $purchase = $this->purchase($party, 150);
        $this->receipt($party, $sale, 75);
        $this->supplierPayment($party, $purchase, 25);

        $summary = $this->ledger()->summary($party);
        $this->assertSame(225.0, $summary['current_receivable']); // 100 + 200 - 75
        $this->assertSame(175.0, $summary['current_payable']);   // 50 + 150 - 25
        $this->assertSame(50.0, $summary['net_balance']);

        $receivable = $this->ledger()->transactions($party, 'receivable');
        $payable = $this->ledger()->transactions($party, 'payable');
        $this->assertTrue($receivable->every(fn ($row) => $row['book'] === 'receivable'));
        $this->assertTrue($payable->every(fn ($row) => $row['book'] === 'payable'));
        $this->assertSame(225.0, $receivable->last()['running_balance']);
        $this->assertSame(175.0, $payable->last()['running_balance']);
    }

    public function test_partial_and_full_payments_update_ledger_and_invoice_status(): void
    {
        $customer = $this->party(Party::TYPE_CUSTOMER, 'Payment Customer');
        $sale = $this->sale($customer, 200);

        $this->receipt($customer, $sale, 80);
        $this->assertSame('partial', $sale->fresh()->payment_status);

        $this->receipt($customer, $sale, 120);
        $this->assertSame('paid', $sale->fresh()->payment_status);
        $this->assertSame(0.0, $this->ledger()->summary($customer)['current_receivable']);
    }

    public function test_ledger_page_shows_filters_and_transactions(): void
    {
        $customer = $this->party(Party::TYPE_CUSTOMER, 'Page Customer', 100);
        $sale = $this->sale($customer, 200);

        $response = $this->get(route('ledger.show', $customer));
        $response->assertOk();
        $response->assertSee('assets/css/accounting.css', false);
        $response->assertSee('assets/js/accounting.js', false);
        $response->assertSee('Sales Invoice '.$sale->invoice_number);
        $response->assertSee('Running Balance');

        $this->get(route('ledger.index'))->assertOk()->assertSee('Page Customer');
        $this->get(route('ledger.show', ['party' => $customer, 'type' => 'receipt']))
            ->assertDontSee('Sales Invoice '.$sale->invoice_number);
    }

    public function test_date_range_statement_has_opening_totals_and_closing(): void
    {
        $customer = $this->party(Party::TYPE_CUSTOMER, 'Statement Customer', 100);
        $this->sale($customer, 200, '2026-12-01');
        $sale = $this->sale($customer, 50, '2026-12-10');
        $this->receipt($customer, $sale, 30, '2026-12-12');

        $statement = $this->ledger()->statement($customer, 'receivable', '2026-12-10', '2026-12-31');
        $this->assertSame(300.0, $statement['opening']);
        $this->assertSame(50.0, $statement['total_debit']);
        $this->assertSame(30.0, $statement['total_credit']);
        $this->assertSame(320.0, $statement['closing']);

        $response = $this->get(route('ledger.statement', [
            'party' => $customer->id, 'book' => 'receivable',
            'from' => '2026-12-10', 'to' => '2026-12-31',
        ]));
        $response->assertOk();
        $response->assertSee('Party Statement');
        $response->assertSee('320.00');
    }

    public function test_cancellation_reverses_ledger_effects_without_deleting_history(): void
    {
        $customer = $this->party(Party::TYPE_CUSTOMER, 'Cancel Customer', 100);
        $sale = $this->sale($customer, 200);
        $this->receipt($customer, $sale, 50);
        $this->assertSame(250.0, $this->ledger()->summary($customer)['current_receivable']);

        $this->post(route('sales.cancel', $sale))->assertSessionHas('success');

        $summary = $this->ledger()->summary($customer);
        $this->assertSame(100.0, $summary['current_receivable']);
        $this->assertSame(0.0, $summary['total_sales']);
        $this->assertSame(0.0, $summary['total_received']);
        $this->assertTrue($this->ledger()->transactions($customer)->every(fn ($row) => $row['type'] === 'opening'));
    }

    public function test_manual_adjustment_is_audited_and_does_not_touch_opening_balance(): void
    {
        $customer = $this->party(Party::TYPE_CUSTOMER, 'Adjust Customer', 100);
        $user = User::create([
            'name' => 'Accountant', 'email' => 'accountant@example.test',
            'password' => bcrypt('secret123'),
        ]);

        $this->actingAs($user)->post(route('ledger.adjust.store', $customer), [
            'book' => 'receivable', 'direction' => 'decrease', 'amount' => 25,
            'adjustment_date' => '2026-12-04', 'reason' => 'Approved write-off',
            'reference' => 'ADJ-1',
        ])->assertRedirect(route('ledger.show', $customer));

        $adjustment = LedgerAdjustment::firstOrFail();
        $this->assertSame($user->id, $adjustment->user_id);
        $this->assertSame(100.0, (float) $customer->fresh()->opening_receivable);
        $this->assertSame(75.0, $this->ledger()->summary($customer)['current_receivable']);

        $rows = $this->ledger()->transactions($customer);
        $this->assertSame('adjustment', $rows->last()['type']);
        $this->assertSame(25.0, $rows->last()['credit']);
        $this->assertSame(75.0, $rows->last()['running_balance']);
    }

    public function test_accounting_dashboard_totals_match_database_records(): void
    {
        $customer = $this->party(Party::TYPE_CUSTOMER, 'Total Customer', 100);
        $supplier = $this->party(Party::TYPE_SUPPLIER, 'Total Supplier', 0, 50);
        $sale = $this->sale($customer, 200);
        $purchase = $this->purchase($supplier, 150);
        $this->receipt($customer, $sale, 80);
        $this->supplierPayment($supplier, $purchase, 40);

        $totals = $this->ledger()->totals();

        $this->assertSame(220.0, $totals['receivables']); // 100 + 200 - 80
        $this->assertSame(160.0, $totals['payables']);   // 50 + 150 - 40
        $this->assertSame(200.0, $totals['sales']);
        $this->assertSame(150.0, $totals['purchases']);
        $this->assertSame(80.0, $totals['received']);
        $this->assertSame(40.0, $totals['paid']);
        $this->assertSame(960.0, $totals['bank']); // 1000 opening - 40 supplier payment

        $response = $this->get(route('accounting.dashboard'));
        $response->assertOk()->assertSee('assets/css/accounting.css', false);
        foreach (['Total Debit (Dr)', 'Total Credit (Cr)', 'Total Cash Balance', 'Total Bank Balance', 'Total Sales', 'Total Purchases', 'Total Customer Payments', 'Total Supplier Payments'] as $card) {
            $response->assertSee($card);
        }
    }

    public function test_balanced_journal_is_posted_and_unbalanced_is_rejected(): void
    {
        $cash = ChartOfAccount::query()->where('code', '1000')->firstOrFail();
        $capital = ChartOfAccount::query()->where('code', '5000')->firstOrFail();

        $this->post(route('accounting.journals.store'), [
            'entry_date' => '2026-12-04',
            'description' => 'Owner capital introduced',
            'reference' => 'CAP-1',
            'lines' => [
                ['chart_account_id' => $cash->id, 'debit' => 500, 'credit' => 0, 'description' => 'Cash'],
                ['chart_account_id' => $capital->id, 'debit' => 0, 'credit' => 500, 'description' => 'Capital'],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $entry = JournalEntry::firstOrFail();
        $this->assertSame('JRN-00001', $entry->entry_number);
        $this->assertSame(2, $entry->lines()->count());
        $this->assertSame(500.0, (float) $entry->lines()->sum('debit'));
        $this->assertSame(500.0, (float) $entry->lines()->sum('credit'));

        $this->post(route('accounting.journals.store'), [
            'entry_date' => '2026-12-04',
            'description' => 'Unbalanced',
            'lines' => [
                ['chart_account_id' => $cash->id, 'debit' => 100, 'credit' => 0],
                ['chart_account_id' => $capital->id, 'debit' => 0, 'credit' => 90],
            ],
        ])->assertSessionHasErrors('lines');

        $this->assertSame(1, JournalEntry::count());

        $show = $this->get(route('accounting.journals.show', $entry));
        $show->assertOk()->assertSee('JRN-00001');

        $gl = $this->get(route('accounting.general-ledger'));
        $gl->assertOk()->assertSee('Owner capital introduced');
        $this->get(route('accounting.chart.index'))->assertOk()->assertSee('Accounts Receivable');
    }

    public function test_unauthorized_access_is_blocked_when_public_workspace_is_disabled(): void
    {
        auth()->logout();
        $this->get(route('accounting.dashboard'))->assertRedirect(route('login'));
        $this->get(route('ledger.index'))->assertRedirect(route('login'));
        $customer = $this->party(Party::TYPE_CUSTOMER, 'Protected Customer');
        $this->get(route('ledger.show', $customer))->assertRedirect(route('login'));
        $this->post(route('ledger.adjust.store', $customer), [
            'book' => 'receivable', 'direction' => 'increase', 'amount' => 10,
            'adjustment_date' => '2026-12-04', 'reason' => 'Test',
        ])->assertRedirect(route('login'));

        $user = User::create([
            'name' => 'Admin', 'email' => 'ledger-admin@example.test',
            'password' => bcrypt('secret123'),
        ]);

        $this->actingAs($user)->get(route('accounting.dashboard'))->assertOk();
    }

    public function test_accounting_css_has_responsive_breakpoints(): void
    {
        $css = (string) file_get_contents(public_path('assets/css/accounting.css'));

        $this->assertStringContainsString('@media (max-width: 767px)', $css);
        $this->assertStringContainsString('@media (max-width: 575px)', $css);
        $this->assertStringContainsString('.ledger-table', $css);
    }

    public function test_chart_of_accounts_can_create_bank_account_with_opening_balance_and_toggle_status(): void
    {
        $this->post(route('accounting.chart.store'), [
            'code' => '1120',
            'name' => 'HBL Main Bank',
            'account_category' => 'bank',
            'opening_balance' => 250000,
            'bank_name' => 'HBL',
            'account_number' => 'PK12HBL000123456',
        ])->assertSessionHasNoErrors()->assertRedirect(route('accounting.chart.index'));

        $chartAccount = ChartOfAccount::where('code', '1120')->firstOrFail();
        $this->assertSame('HBL Main Bank', $chartAccount->name);
        $this->assertSame('asset', $chartAccount->account_type);
        $this->assertSame('active', $chartAccount->status);

        $cashAccount = CashAccount::where('account_name', 'HBL Main Bank')->firstOrFail();
        $this->assertSame('bank', $cashAccount->account_type);
        $this->assertSame(250000.0, (float) $cashAccount->opening_balance);
        $this->assertSame('HBL', $cashAccount->bank_name);
        $this->assertSame('PK12HBL000123456', $cashAccount->account_number);

        $entry = JournalEntry::where('reference', 'opening_account:'.$chartAccount->id)->firstOrFail();
        $this->assertSame(250000.0, (float) $entry->lines()->sum('debit'));
        $this->assertSame(250000.0, (float) $entry->lines()->sum('credit'));

        $this->get(route('accounting.chart.index'))
            ->assertOk()
            ->assertSee('1120')
            ->assertSee('HBL Main Bank')
            ->assertSee('250,000.00');

        $this->patch(route('accounting.chart.toggle', $chartAccount))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('accounting.chart.index'));
        $this->assertSame('inactive', $chartAccount->fresh()->status);

        $this->patch(route('accounting.chart.toggle', $chartAccount))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('accounting.chart.index'));
        $this->assertSame('active', $chartAccount->fresh()->status);
    }

    public function test_trial_balance_and_accounting_dashboard_show_live_party_ledgers_and_balanced_totals(): void
    {
        $customer = $this->party(Party::TYPE_CUSTOMER, 'TB Customer', 0);
        $this->sale($customer, 500, '2026-12-10');

        $cashAcc = ChartOfAccount::firstOrCreate(['code' => '1010'], ['name' => 'Cash in Hand', 'account_type' => 'asset', 'status' => 'active']);
        $salesAcc = ChartOfAccount::firstOrCreate(['code' => '4010'], ['name' => 'Sales Revenue', 'account_type' => 'income', 'status' => 'active']);

        app(\App\Services\JournalService::class)->create([
            'entry_date' => '2026-12-10',
            'description' => 'Cash sale journal',
            'lines' => [
                ['chart_account_id' => $cashAcc->id, 'debit' => 1500, 'credit' => 0],
                ['chart_account_id' => $salesAcc->id, 'debit' => 0, 'credit' => 1500],
            ],
        ], null);

        $this->get(route('accounting.dashboard'))
            ->assertOk()
            ->assertSee('TB Customer')
            ->assertSee('500.00');

        $this->get(route('accounting.trial-balance'))
            ->assertOk()
            ->assertSee('Trial Balance')
            ->assertSee('Balanced (Dr = Cr)')
            ->assertSee('Cash in Hand')
            ->assertSee('Sales Revenue')
            ->assertSee('1,500.00');

        $this->get(route('reports.show', 'trial-balance'))
            ->assertOk()
            ->assertSee('Cash in Hand')
            ->assertSee('Sales Revenue');
    }

    public function test_outgoing_payment_from_named_bank_reduces_its_trial_balance_account(): void
    {
        $this->post(route('accounting.chart.store'), [
            'code' => '1130',
            'name' => 'Meezan',
            'account_category' => 'bank',
            'opening_balance' => 100000,
            'bank_name' => 'Meezan Bank',
        ])->assertSessionHasNoErrors();

        $meezanCash = CashAccount::where('account_name', 'Meezan')->firstOrFail();
        $meezanChart = ChartOfAccount::where('name', 'Meezan')->firstOrFail();

        $supplier = $this->party(Party::TYPE_SUPPLIER, 'Meezan Supplier', 0);
        $purchase = $this->purchase($supplier, 40000, '2026-12-22');

        $this->post(route('payments.outgoing.store'), [
            'party_id' => $supplier->id,
            'payment_date' => '2026-12-22',
            'amount' => 25000,
            'method' => 'bank_transfer',
            'account_id' => $meezanCash->id,
            'reference' => 'MEEZAN-01',
            'allocations' => [$purchase->id => 25000],
        ])->assertSessionHasNoErrors();

        $trial = app(\App\Services\JournalService::class)->trialBalance();
        $meezanRow = collect($trial['rows'])->firstWhere('code', $meezanChart->code);

        $this->assertNotNull($meezanRow);
        $this->assertSame(100000.0, $meezanRow['debit']);
        $this->assertSame(25000.0, $meezanRow['credit']);
        $this->assertSame(75000.0, $meezanRow['debit_balance']);
        $this->assertTrue($trial['balanced']);

        $this->get(route('accounting.trial-balance'))
            ->assertOk()
            ->assertSee('Meezan')
            ->assertSee('75,000.00');
    }

    public function test_journal_entry_page_displays_parties_and_posts_party_journal_to_ledger(): void
    {
        $party = $this->party(Party::TYPE_CUSTOMER, 'Journal Party A', 0);
        $cash = ChartOfAccount::where('code', '1000')->firstOrFail();

        $this->get(route('accounting.journals.create'))
            ->assertOk()
            ->assertSee('From — Credit (Cr)')
            ->assertSee('To — Debit (Dr)')
            ->assertSee('Search account or party...');

        $this->getJson(route('accounting.journals.targets', ['q' => 'Journal Party A']))
            ->assertOk()
            ->assertJsonFragment(['value' => 'party:'.$party->id]);

        $this->post(route('accounting.journals.store'), [
            'entry_date' => '2026-12-23',
            'description' => 'Cash paid to party via journal',
            'lines' => [
                ['target' => 'account:'.$cash->id, 'debit' => 0, 'credit' => 5000, 'description' => 'Cash out'],
                ['target' => 'party:'.$party->id, 'debit' => 5000, 'credit' => 0, 'description' => 'Given to Party A'],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $entry = JournalEntry::latest('id')->firstOrFail();
        $this->assertTrue($entry->lines()->where('party_id', $party->id)->exists());
        $this->assertSame(5000.0, $this->ledger()->summary($party->fresh())['current_receivable']);

        $this->get(route('accounting.journals.show', $entry))
            ->assertOk()
            ->assertSee('Journal Party A');
    }
}
