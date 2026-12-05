<?php

namespace Tests\Feature;

use App\Models\CashAccount;
use App\Models\Category;
use App\Models\JournalEntry;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReturn;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\SaleReturn;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Services\CashAccountService;
use App\Services\JournalService;
use App\Services\LedgerService;
use App\Services\ReportingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReturnsManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(\App\Models\User::factory()->create());
    }

    private function party(string $name, string $type = Party::TYPE_CUSTOMER, float $receivable = 0, float $payable = 0): Party
    {
        return Party::create([
            'party_code' => Party::generateCode(),
            'party_name' => $name,
            'party_type' => $type,
            'mobile' => '0500000001',
            'opening_receivable' => $receivable,
            'opening_payable' => $payable,
            'status' => Party::STATUS_ACTIVE,
        ]);
    }

    private function product(string $name, float $opening, float $purchasePrice, float $salePrice): Product
    {
        $product = Product::create([
            'product_name' => $name,
            'sku' => strtoupper(str_replace(' ', '-', $name)).'-SKU',
            'category_id' => Category::query()->value('id'),
            'unit_id' => Unit::query()->value('id'),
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

    private function sale(Party $party, Product $product, float $quantity, float $price, float $paid = 0): Sale
    {
        $total = round($quantity * $price, 2);
        $sale = Sale::create([
            'invoice_number' => Sale::generateInvoiceNumber(),
            'party_id' => $party->id,
            'sale_date' => '2026-12-01',
            'subtotal' => $total,
            'discount_type' => Sale::DISCOUNT_FIXED,
            'discount_value' => 0,
            'discount_amount' => 0,
            'grand_total' => $total,
            'paid_amount' => $paid,
            'due_amount' => round($total - $paid, 2),
            'payment_status' => $paid >= $total ? Sale::PAYMENT_PAID : ($paid > 0 ? Sale::PAYMENT_PARTIAL : Sale::PAYMENT_UNPAID),
            'status' => Sale::STATUS_CONFIRMED,
        ]);
        $sale->items()->create([
            'product_id' => $product->id,
            'quantity' => $quantity,
            'sale_price' => $price,
            'discount' => 0,
            'total' => $total,
        ]);

        if ($paid > 0) {
            SalePayment::create([
                'sale_id' => $sale->id,
                'party_id' => $party->id,
                'amount' => $paid,
                'payment_date' => '2026-12-01',
                'method' => 'cash',
                'account_id' => CashAccount::query()->where('account_name', 'Cash')->value('id'),
                'status' => 'completed',
            ]);
        }

        return $sale;
    }

    private function purchase(Party $party, Product $product, float $quantity, float $price, float $paid = 0): Purchase
    {
        $total = round($quantity * $price, 2);
        $purchase = Purchase::create([
            'invoice_number' => Purchase::generateInvoiceNumber(),
            'party_id' => $party->id,
            'purchase_date' => '2026-12-01',
            'subtotal' => $total,
            'discount_type' => Purchase::DISCOUNT_FIXED,
            'discount_value' => 0,
            'discount_amount' => 0,
            'grand_total' => $total,
            'paid_amount' => $paid,
            'due_amount' => round($total - $paid, 2),
            'payment_status' => $paid >= $total ? Purchase::PAYMENT_PAID : ($paid > 0 ? Purchase::PAYMENT_PARTIAL : Purchase::PAYMENT_UNPAID),
            'status' => Purchase::STATUS_CONFIRMED,
        ]);
        $purchase->items()->create([
            'product_id' => $product->id,
            'quantity' => $quantity,
            'purchase_price' => $price,
            'discount' => 0,
            'total' => $total,
        ]);

        // real purchase adds stock (existing PurchaseStockService); test setup must mirror production
        app(\App\Services\PurchaseStockService::class)->apply($purchase->load('items'), null);

        // REALISTIC (approved rule): represent `paid` as an actual PurchasePayment (cash/bank); no inconsistent invoice/payment data
        if ($paid > 0) {
            $account = \App\Models\CashAccount::firstOrCreate(['account_name' => 'Cash'], ['account_type' => 'cash', 'opening_balance' => 100000]);
            \App\Models\PurchasePayment::create([
                'purchase_id' => $purchase->id, 'party_id' => $party->id, 'amount' => round($paid, 2),
                'payment_date' => '2026-12-01', 'method' => 'cash', 'account_id' => $account->id,
                'transaction_number' => 'PAY-'.uniqid(), 'status' => 'completed',
            ]);
        }

        return $purchase;
    }

    private function salePayload(Sale $sale, array $lines, string $settlement = SaleReturn::SETTLEMENT_INVOICE, ?int $accountId = null): array
    {
        return [
            'sale_id' => $sale->id,
            'return_date' => '2026-12-04',
            'reason' => 'Test return',
            'settlement' => $settlement,
            'account_id' => $accountId,
            'notes' => 'Automated test',
            'items' => $lines,
        ];
    }

    private function saleLine(Sale $sale, float $quantity, string $condition = 'good'): array
    {
        return [
            'sale_item_id' => $sale->items()->first()->id,
            'quantity' => $quantity,
            'condition' => $condition,
        ];
    }

    public function test_excessive_and_duplicate_return_quantities_are_rejected(): void
    {
        $customer = $this->party('Return Customer');
        $product = $this->product('Validation Return Product', 20, 100, 150);
        $sale = $this->sale($customer, $product, 5, 150);

        $this->post(route('sales-returns.store'), $this->salePayload($sale, [$this->saleLine($sale, 6)]))
            ->assertSessionHasErrors('items');
        $this->assertSame(0, SaleReturn::count());
        $this->assertSame('20.000', (string) $product->stock->fresh()->quantity);

        $this->post(route('sales-returns.store'), $this->salePayload($sale, [
            $this->saleLine($sale, 2), $this->saleLine($sale, 2),
        ]))->assertSessionHasErrors('items');
        $this->assertSame(0, SaleReturn::count());
    }

    public function test_partial_sales_return_updates_stock_receivable_and_invoice_status(): void
    {
        $customer = $this->party('Partial Return Customer', Party::TYPE_CUSTOMER, 100);
        $product = $this->product('Partial Return Product', 10, 100, 150);
        $sale = $this->sale($customer, $product, 10, 150);

        $this->post(route('sales-returns.store'), $this->salePayload($sale, [$this->saleLine($sale, 4)]))
            ->assertRedirect();

        $return = SaleReturn::firstOrFail();
        $this->assertSame('600.00', (string) $return->return_amount);
        $this->assertSame('600.00', (string) $return->adjustment_amount);
        $this->assertSame('SRT-00001', $return->return_number);
        $this->assertSame('14.000', (string) $product->stock->fresh()->quantity);
        $this->assertSame('600.00', (string) $sale->fresh()->paid_amount);
        $this->assertSame('900.00', (string) $sale->fresh()->due_amount);
        $this->assertSame('partial', $sale->fresh()->return_status);
        $this->assertSame('4.000', (string) $sale->items()->first()->returned_quantity);
        $this->assertTrue(app(JournalService::class)->totals()['balanced']);

        $rows = app(LedgerService::class)->transactions($customer->fresh());
        $this->assertTrue($rows->contains('type', 'sale_return'));
    }

    public function test_paid_invoice_bank_refund_decreases_bank_but_not_receivable_and_cancel_reverses_it(): void
    {
        $customer = $this->party('Refund Customer');
        $product = $this->product('Refund Product', 10, 100, 150);
        $sale = $this->sale($customer, $product, 10, 150, 1500);
        $bank = CashAccount::create([
            'account_name' => 'Bank', 'account_type' => CashAccount::TYPE_BANK,
            'opening_balance' => 5000, 'status' => CashAccount::STATUS_ACTIVE,
        ]);

        $this->post(route('sales-returns.store'), $this->salePayload(
            $sale, [$this->saleLine($sale, 4)], SaleReturn::SETTLEMENT_BANK, $bank->id
        ))->assertRedirect();

        $return = SaleReturn::firstOrFail();
        $this->assertSame('600.00', (string) $return->return_amount);
        // normalize numeric formatting: no thousands separator; production balance unchanged
        $this->assertSame('4400.00', number_format(app(CashAccountService::class)->balance($bank->fresh()), 2, '.', ''));
        $this->assertSame('1500.00', (string) $sale->fresh()->paid_amount);
        $this->assertSame('0.00', (string) $sale->fresh()->due_amount);
        $this->assertSame('14.000', (string) $product->stock->fresh()->quantity);

        $this->post(route('sales-returns.cancel', $return))->assertRedirect();
        $this->assertSame('5000.00', number_format(app(CashAccountService::class)->balance($bank->fresh()), 2, '.', ''));
        $this->assertSame('10.000', (string) $product->stock->fresh()->quantity);
        $this->assertSame(SaleReturn::STATUS_CANCELLED, $return->fresh()->status);
        $this->assertTrue($return->fresh()->effects_reversed);
        $this->assertTrue(app(JournalService::class)->totals()['balanced']);
    }

    public function test_edit_reverses_old_effects_and_reposts_new_version(): void
    {
        $customer = $this->party('Edit Return Customer');
        $product = $this->product('Edit Return Product', 20, 100, 150);
        $sale = $this->sale($customer, $product, 10, 150);

        $this->post(route('sales-returns.store'), $this->salePayload($sale, [$this->saleLine($sale, 2, 'damaged')]));
        $return = SaleReturn::firstOrFail();

        $this->put(route('sales-returns.update', $return), $this->salePayload($sale, [$this->saleLine($sale, 5)]))
            ->assertRedirect();

        $this->assertSame(2, $return->fresh()->version);
        $this->assertSame('750.00', (string) $return->fresh()->return_amount);
        $this->assertSame('25.000', (string) $product->stock->fresh()->quantity);
        $this->assertSame('750.00', (string) $sale->fresh()->paid_amount);
        $this->assertSame(6, JournalEntry::count());
        $this->assertTrue(app(JournalService::class)->totals()['balanced']);
        $this->assertSame(1, $return->fresh()->auditLogs()->where('action', 'updated')->count());
    }

    public function test_purchase_return_reduces_stock_payable_and_full_return_creates_supplier_credit(): void
    {
        $supplier = $this->party('Return Supplier', Party::TYPE_SUPPLIER);
        $product = $this->product('Purchase Return Product', 0, 100, 150);
        $purchase = $this->purchase($supplier, $product, 10, 100, 1000);

        $payload = fn (float $qty, string $settlement) => [
            'purchase_id' => $purchase->id,
            'return_date' => '2026-12-04',
            'reason' => 'Supplier return',
            'settlement' => $settlement,
            'notes' => null,
            'items' => [[
                'purchase_item_id' => $purchase->items()->first()->id,
                'quantity' => $qty,
                'condition' => 'good',
            ]],
        ];

        $this->post(route('purchase-returns.store'), $payload(3, PurchaseReturn::SETTLEMENT_INVOICE))->assertRedirect();
        // approved rule: paid_amount = actual cash/bank only (NOT inflated by return); due = max(0, grand-returned-paid)
        $this->assertSame('7.000', (string) $product->stock->fresh()->quantity);            // stock reduced once
        $this->assertSame('1000.00', (string) $purchase->fresh()->paid_amount);             // not inflated by return
        $this->assertSame('0.00', (string) $purchase->fresh()->due_amount);                 // never negative (adjusted 700 <= paid 1000)
        $this->assertSame('partial', $purchase->fresh()->return_status);

        $this->post(route('purchase-returns.store'), $payload(7, PurchaseReturn::SETTLEMENT_CREDIT))->assertRedirect();
        $this->assertSame('0.000', (string) $product->stock->fresh()->quantity);
        $this->assertSame('1000.00', (string) $purchase->fresh()->paid_amount);             // actual paid unchanged
        $this->assertSame('0.00', (string) $purchase->fresh()->due_amount);                 // never negative
        $this->assertSame('full', $purchase->fresh()->return_status);
        $this->assertSame('10.000', (string) $purchase->items()->first()->returned_quantity); // total returned across partial + full
        $this->assertTrue(app(JournalService::class)->totals()['balanced']);

        // supplier credit tracked separately (settlement type) + adjusted payable reconciles in supplier ledger
        $creditReturn = PurchaseReturn::where('settlement', PurchaseReturn::SETTLEMENT_CREDIT)->where('status', PurchaseReturn::STATUS_APPROVED)->first();
        $this->assertNotNull($creditReturn);
        $summary = app(LedgerService::class)->summary($supplier->fresh());
        $this->assertGreaterThanOrEqual(0.0, round((float) $summary['current_payable'], 2));

        $rows = app(LedgerService::class)->transactions($supplier->fresh());
        $this->assertSame(2, $rows->where('type', 'purchase_return')->count());
    }

    public function test_party_ledger_reports_returns_and_refund_rows_have_zero_balance_effect(): void
    {
        $customer = $this->party('Ledger Return Customer');
        $product = $this->product('Ledger Return Product', 10, 100, 150);
        $sale = $this->sale($customer, $product, 10, 150, 1500);
        $bank = CashAccount::create([
            'account_name' => 'Bank', 'account_type' => CashAccount::TYPE_BANK,
            'opening_balance' => 500, 'status' => CashAccount::STATUS_ACTIVE,
        ]);

        $this->post(route('sales-returns.store'), $this->salePayload(
            $sale, [$this->saleLine($sale, 2)], SaleReturn::SETTLEMENT_BANK, $bank->id
        ));

        $ledger = app(LedgerService::class);
        $rows = $ledger->transactions($customer->fresh());
        $refundRow = $rows->firstWhere('type', 'sale_return');
        $this->assertNotNull($refundRow);
        $this->assertSame(0.0, (float) $refundRow['credit']);
        $summary = $ledger->summary($customer->fresh());
        $this->assertSame(300.0, $summary['sales_returns_total']);
        $this->assertSame(0.0, $summary['sales_returns_adjusted']);
        $this->assertSame(0.0, $summary['current_receivable']);

        $response = $this->get(route('ledger.export', $customer));
        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $response->assertSee('Sales Return', false);
    }

    public function test_profit_and_loss_is_net_of_sales_returns_and_inventory_reversal(): void
    {
        $customer = $this->party('P&L Return Customer');
        $product = $this->product('P&L Return Product', 10, 100, 150);
        $sale = $this->sale($customer, $product, 10, 150);

        $this->post(route('sales-returns.store'), $this->salePayload($sale, [$this->saleLine($sale, 4)]));

        $pnl = app(ReportingService::class)->profitAndLoss('2026-12-01', '2026-12-31');
        $this->assertSame(1500.0, $pnl['gross_sales']);
        $this->assertSame(600.0, $pnl['sales_returns']);
        $this->assertSame(900.0, $pnl['sales_revenue']);
        $this->assertSame(600.0, $pnl['cost_of_goods_sold']);
        $this->assertSame(300.0, $pnl['gross_profit']);
    }

    public function test_printable_return_voucher_and_index_are_available(): void
    {
        $customer = $this->party('Print Return Customer');
        $product = $this->product('Print Return Product', 10, 100, 150);
        $sale = $this->sale($customer, $product, 10, 150);

        $this->post(route('sales-returns.store'), $this->salePayload($sale, [$this->saleLine($sale, 2)]));
        $return = SaleReturn::firstOrFail();

        $this->get(route('sales-returns.print', $return))
            ->assertOk()
            ->assertSee('Sales Return Voucher')
            ->assertSee($return->return_number)
            ->assertSee('300.00');

        $this->get(route('sales-returns.index'))
            ->assertOk()
            ->assertSee($return->return_number);
    }

    public function test_approval_requires_an_authorized_user_when_public_workspace_is_disabled(): void
    {
        auth()->logout();
        $customer = $this->party('Secure Return Customer');
        $product = $this->product('Secure Return Product', 10, 100, 150);
        $sale = $this->sale($customer, $product, 10, 150);
        $payload = $this->salePayload($sale, [$this->saleLine($sale, 1)]);

        $this->post(route('sales-returns.store'), $payload)->assertRedirect(route('login'));

        $user = User::create([
            'name' => 'Accountant', 'email' => 'accountant@example.test',
            'password' => bcrypt('secret123'),
        ]);
        $this->actingAs($user)->post(route('sales-returns.store'), $payload)->assertRedirect(route('login'));

        $role = Role::create(['name' => 'Super Admin', 'slug' => 'super-admin', 'status' => Role::STATUS_ACTIVE]);
        $user->update(['role_id' => $role->id]);

        $this->actingAs($user->fresh())->post(route('sales-returns.store'), $payload)->assertRedirect();
        $this->assertSame(1, SaleReturn::count());
    }
}
