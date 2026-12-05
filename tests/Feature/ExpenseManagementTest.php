<?php

namespace Tests\Feature;

use App\Models\CashAccount;
use App\Models\Category;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Unit;
use App\Services\CashAccountService;
use App\Services\ExpenseService;
use App\Services\ReportingService;
use App\Services\SaleStockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpenseManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(\App\Models\User::factory()->create());
    }

    private function cashAccount(float $opening = 1000, string $type = 'cash'): CashAccount
    {
        $account = CashAccount::firstOrCreate(['account_name' => $type === 'bank' ? 'Bank' : 'Cash'], ['account_type' => $type, 'opening_balance' => 0]);
        $account->opening_balance = $opening; $account->save();
        return $account->fresh();
    }

    private function category(string $name = 'Office Rent'): ExpenseCategory
    {
        return ExpenseCategory::firstOrCreate(['name' => $name], ['slug' => \Illuminate\Support\Str::slug($name), 'status' => 'active']);
    }

    public function test_default_categories_exist(): void
    {
        // trigger migration seed
        $names = ['Office Rent','Employee Salaries','Electricity','Internet','Telephone','Transportation','Fuel','Maintenance','Marketing','Office Supplies','Other Expenses'];
        foreach ($names as $n) $this->assertTrue(ExpenseCategory::where('name', $n)->exists(), "missing $n");
    }

    public function test_expense_creation_cash_and_bank_and_accounting(): void
    {
        $cash = $this->cashAccount(1000, 'cash');
        $bank = $this->cashAccount(5000, 'bank');
        $svc = app(ExpenseService::class);
        $accounts = app(CashAccountService::class);

        $cashBefore = $accounts->balance($cash);
        $bankBefore = $accounts->balance($bank);

        $cashExpense = $svc->create([
            'expense_date' => '2026-12-01', 'expense_category_id' => $this->category()->id, 'title' => 'Rent', 'amount' => 200,
            'payment_method' => 'cash', 'account_id' => $cash->id,
        ], null);

        $this->assertStringStartsWith('EXP-', $cashExpense->expense_number);
        $this->assertSame($cashBefore - 200, $accounts->balance($cash->fresh()));      // cash decreased
        $this->assertSame($bankBefore, $accounts->balance($bank->fresh()));            // bank untouched
        $this->assertNotNull($cashExpense->journal_entry_id);                          // accounting posted

        // bank expense decreases bank
        $svc->create(['expense_date' => '2026-12-01', 'expense_category_id' => $this->category('Fuel')->id, 'title' => 'Fuel', 'amount' => 150, 'payment_method' => 'bank', 'account_id' => $bank->id], null);
        $this->assertSame($bankBefore - 150, $accounts->balance($bank->fresh()));

        // appropriate expense account + no duplicate: balanced journal
        $journal = JournalEntry::with('lines')->find($cashExpense->journal_entry_id);
        $this->assertSame(round((float)$journal->lines->sum('debit'),2), round((float)$journal->lines->sum('credit'),2));
        $expenseLine = $journal->lines->firstWhere(fn ($l) => \App\Models\ChartOfAccount::find($l->chart_account_id)?->account_type === 'expense');
        $this->assertNotNull($expenseLine);
    }

    public function test_editing_reverses_and_reposts_no_double(): void
    {
        $cash = $this->cashAccount(1000, 'cash');
        $svc = app(ExpenseService::class);
        $accounts = app(CashAccountService::class);

        $expense = $svc->create(['expense_date' => '2026-12-01', 'expense_category_id' => $this->category()->id, 'title' => 'Rent', 'amount' => 200, 'payment_method' => 'cash', 'account_id' => $cash->id], null);
        $this->assertSame(800.0, $accounts->balance($cash->fresh()));

        $svc->update($expense, ['amount' => 300, 'title' => 'Rent up'], null);
        $this->assertSame(700.0, $accounts->balance($cash->fresh())); // 1000 - 300, not -200-300

        // expense-account net in journal == 300 once
        $expenseAccountId = \App\Models\ChartOfAccount::where('code', '4100')->value('id');
        $net = round((float) JournalLine::where('chart_account_id', $expenseAccountId)->sum('debit') - (float) JournalLine::where('chart_account_id', $expenseAccountId)->sum('credit'), 2);
        $this->assertSame(300.0, $net);
    }

    public function test_cancellation_reverses_effects_and_excludes(): void
    {
        $cash = $this->cashAccount(1000, 'cash');
        $svc = app(ExpenseService::class);
        $accounts = app(CashAccountService::class);

        $expense = $svc->create(['expense_date' => '2026-12-01', 'expense_category_id' => $this->category()->id, 'title' => 'Rent', 'amount' => 200, 'payment_method' => 'cash', 'account_id' => $cash->id], null);
        $this->assertSame(800.0, $accounts->balance($cash->fresh()));

        $svc->cancel($expense, null);
        $this->assertTrue($expense->fresh()->isCancelled());
        $this->assertSame(1000.0, $accounts->balance($cash->fresh())); // restored

        // expense-account net in journal == 0 after reversal
        $expenseAccountId = \App\Models\ChartOfAccount::where('code', '4100')->value('id');
        $net = round((float) JournalLine::where('chart_account_id', $expenseAccountId)->sum('debit') - (float) JournalLine::where('chart_account_id', $expenseAccountId)->sum('credit'), 2);
        $this->assertSame(0.0, $net);
    }

    public function test_profit_and_loss_uses_expenses_date_range_and_no_double_count(): void
    {
        // revenue 600
        $category = Category::firstOrCreate(['category_name' => 'General'], ['category_code' => 'GEN']);
        $unit = Unit::firstOrCreate(['unit_name' => 'Pieces'], ['short_name' => 'PCS']);
        $party = Party::create(['party_code' => 'C1', 'party_name' => 'Cust', 'party_type' => 'customer', 'mobile' => '1', 'status' => 'active', 'opening_receivable' => 0, 'opening_payable' => 0]);
        $product = Product::create(['product_name' => 'P', 'sku' => 'P1', 'category_id' => $category->id, 'unit_id' => $unit->id, 'purchase_price' => 100, 'sale_price' => 150, 'opening_stock' => 10, 'minimum_stock' => 1, 'status' => 'active']);
        ProductStock::updateOrCreate(['product_id' => $product->id], ['quantity' => 10]);
        $sale = Sale::create(['invoice_number' => 'S1', 'party_id' => $party->id, 'sale_date' => '2026-12-01', 'subtotal' => 600, 'discount_amount' => 0, 'grand_total' => 600, 'paid_amount' => 600, 'due_amount' => 0, 'payment_status' => 'paid', 'status' => 'confirmed']);
        SaleItem::create(['sale_id' => $sale->id, 'product_id' => $product->id, 'quantity' => 4, 'sale_price' => 150, 'discount' => 0, 'total' => 600]);

        $cash = $this->cashAccount(5000, 'cash');
        $svc = app(ExpenseService::class);

        // expense in period
        $svc->create(['expense_date' => '2026-12-05', 'expense_category_id' => $this->category('Electricity')->id, 'title' => 'Bill', 'amount' => 100, 'payment_method' => 'cash', 'account_id' => $cash->id], null);
        // expense OUT of period
        $svc->create(['expense_date' => '2026-11-05', 'expense_category_id' => $this->category('Electricity')->id, 'title' => 'Old', 'amount' => 999, 'payment_method' => 'cash', 'account_id' => $cash->id], null);
        // cancelled expense
        $cancelled = $svc->create(['expense_date' => '2026-12-06', 'expense_category_id' => $this->category('Marketing')->id, 'title' => 'Ad', 'amount' => 500, 'payment_method' => 'cash', 'account_id' => $cash->id], null);
        $svc->cancel($cancelled, null);

        $pnl = app(ReportingService::class)->profitAndLoss('2026-12-01', '2026-12-31');

        $this->assertSame(600.0, $pnl['sales_revenue']);
        $this->assertSame(100.0, $pnl['operating_expenses']);     // only active in-period expense, counted once
        $this->assertSame(100.0, $pnl['total_expenses']);
        $this->assertSame(1, $pnl['expense_count']);
        $this->assertTrue($pnl['expenses_tracked']);
        $this->assertSame(round(600 - 400, 2), round($pnl['gross_profit'], 2)); // cogs 4*100=400
        $this->assertSame(round($pnl['gross_profit'] - 100, 2), round($pnl['net_profit'], 2));
        // purchase invoices / supplier payments not counted as expenses (none added here anyway)
        // category breakdown
        $this->assertSame('Electricity', $pnl['expense_category_breakdown'][0]['category']);
        $this->assertSame(100.0, $pnl['expense_category_breakdown'][0]['total']);
    }

    public function test_custom_category_creation(): void
    {
        $this->post(route('expenses.categories.store'), ['name' => 'Software Licenses'])->assertRedirect();
        $this->assertDatabaseHas('expense_categories', ['name' => 'Software Licenses']);
    }

    public function test_expense_web_crud_and_print_render(): void
    {
        $cash = $this->cashAccount(1000, 'cash');
        $cat = $this->category();

        $this->get(route('expenses.index'))->assertStatus(200);
        $this->get(route('expenses.create'))->assertStatus(200);

        $this->post(route('expenses.store'), [
            'expense_date' => '2026-12-01', 'expense_category_id' => $cat->id, 'title' => 'Rent', 'amount' => 200,
            'payment_method' => 'cash', 'account_id' => $cash->id,
        ])->assertRedirect();

        $expense = Expense::firstOrFail();
        $this->get(route('expenses.show', $expense))->assertStatus(200);
        $this->get(route('expenses.edit', $expense))->assertStatus(200);
        $this->get(route('expenses.print', $expense))->assertStatus(200);
        $this->put(route('expenses.update', $expense), ['title' => 'Rent 2', 'amount' => 250, 'expense_date' => '2026-12-01', 'expense_category_id' => $cat->id, 'payment_method' => 'cash', 'account_id' => $cash->id])->assertRedirect();
        $this->post(route('expenses.cancel', $expense))->assertRedirect();
        $this->assertTrue($expense->fresh()->isCancelled());
        // audit logs
        $this->assertTrue($expense->fresh()->auditLogs->count() >= 2);
    }
}
