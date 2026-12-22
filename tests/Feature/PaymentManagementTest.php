<?php

namespace Tests\Feature;

use App\Models\CashAccount;
use App\Models\Category;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Services\CashAccountService;
use App\Services\PartyLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentManagementTest extends TestCase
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
            'product_name' => 'Payment Product',
            'sku' => 'PAY-PRODUCT-SKU',
            'category_id' => Category::query()->value('id'),
            'unit_id' => Unit::query()->value('id'),
            'purchase_price' => 10,
            'sale_price' => 20,
            'opening_stock' => 50,
            'minimum_stock' => 0,
            'status' => Product::STATUS_ACTIVE,
        ]);
        ProductStock::create(['product_id' => $product->id, 'quantity' => 50]);
        StockMovement::create([
            'product_id' => $product->id, 'type' => StockMovement::TYPE_OPENING,
            'quantity' => 50, 'balance_after' => 50,
        ]);

        return $product;
    }

    private function sale(Party $customer, float $amount = 200): Sale
    {
        $product = $this->product();

        $this->post(route('sales.store'), [
            'party_id' => $customer->id,
            'sale_date' => '2026-12-01',
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => $amount / 20,
                'sale_price' => 20,
                'discount' => 0,
            ]],
        ])->assertSessionHasNoErrors();

        return Sale::latest('id')->firstOrFail();
    }

    private function purchase(Party $supplier, float $amount = 200): Purchase
    {
        $product = $this->product();

        $this->post(route('purchases.store'), [
            'party_id' => $supplier->id,
            'purchase_date' => '2026-12-01',
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => $amount / 10,
                'purchase_price' => 10,
                'discount' => 0,
            ]],
        ])->assertSessionHasNoErrors();

        return Purchase::latest('id')->firstOrFail();
    }

    private function receiptData(Party $customer, float $amount, array $invoices, ?CashAccount $account = null): array
    {
        $allocations = [];
        foreach ($invoices as $invoice) {
            $allocations[$invoice->id] = $amount;
        }

        return [
            'party_id' => $customer->id,
            'payment_date' => '2026-12-04',
            'amount' => $amount,
            'method' => 'cash',
            'account_id' => ($account ?? CashAccount::query()->where('account_name', 'Cash')->firstOrFail())->id,
            'reference' => 'RCP-REF-1',
            'notes' => 'Test receipt',
            'allocations' => $allocations,
        ];
    }

    private function paymentData(Party $supplier, float $amount, array $invoices, CashAccount $account): array
    {
        $allocations = [];
        foreach ($invoices as $invoice) {
            $allocations[$invoice->id] = $amount;
        }

        return [
            'party_id' => $supplier->id,
            'payment_date' => '2026-12-04',
            'amount' => $amount,
            'method' => 'bank_transfer',
            'account_id' => $account->id,
            'reference' => 'PAY-REF-1',
            'notes' => 'Test payment',
            'allocations' => $allocations,
        ];
    }

    public function test_dashboard_uses_real_figures_and_default_cash_account(): void
    {
        $this->assertDatabaseHas('cash_accounts', ['account_name' => 'Cash', 'account_type' => 'cash']);

        $response = $this->get(route('payments.dashboard'));
        $response->assertOk();
        $response->assertSee('assets/css/payments.css', false);
        foreach (['Total Cash In', 'Total Cash Out', 'Current Cash Balance', 'Total Customer Receipts', 'Total Supplier Payments', "Today's Transactions"] as $card) {
            $response->assertSee($card);
        }
        $response->assertSee('0.00');
    }

    public function test_customer_receipt_reduces_receivable_and_increases_account_balance(): void
    {
        $customer = $this->party(Party::TYPE_CUSTOMER, 'Pay Customer', 100);
        $sale = $this->sale($customer, 200);

        $this->post(route('payments.receipts.store'), $this->receiptData($customer, 80, [$sale]))
            ->assertRedirect(route('payments.history'))
            ->assertSessionHas('success');

        $sale->refresh();
        $this->assertSame('80.00', (string) $sale->paid_amount);
        $this->assertSame('120.00', (string) $sale->due_amount);
        $this->assertSame('partial', $sale->payment_status);

        $payment = $sale->payments()->firstOrFail();
        $this->assertSame('RCP-00001', $payment->transaction_number);
        $this->assertSame('80.00', (string) $payment->amount);
        $this->assertSame('cash', $payment->method);
        $this->assertNotNull($payment->account_id);

        $account = CashAccount::query()->where('account_name', 'Cash')->firstOrFail();
        $this->assertSame(80.0, app(CashAccountService::class)->balance($account));

        $summary = app(PartyLedgerService::class)->summary($customer->fresh());
        $this->assertSame(80.0, $summary['total_received']);
        $this->assertSame(220.0, $summary['current_receivable']); // 100 opening + 120 due
    }

    public function test_full_receipt_marks_invoice_paid(): void
    {
        $customer = $this->party(Party::TYPE_CUSTOMER, 'Full Receipt Customer');
        $sale = $this->sale($customer, 200);

        $this->post(route('payments.receipts.store'), $this->receiptData($customer, 200, [$sale]))
            ->assertSessionHasNoErrors();

        $sale->refresh();
        $this->assertSame('0.00', (string) $sale->due_amount);
        $this->assertSame('paid', $sale->payment_status);
    }

    public function test_supplier_payment_reduces_payable_and_account_balance(): void
    {
        $supplier = $this->party(Party::TYPE_SUPPLIER, 'Pay Supplier', 0, 300);
        $purchase = $this->purchase($supplier, 200);
        $bank = CashAccount::create([
            'account_name' => 'Main Bank', 'account_type' => 'bank',
            'opening_balance' => 1000, 'status' => 'active',
        ]);

        $this->post(route('payments.outgoing.store'), $this->paymentData($supplier, 50, [$purchase], $bank))
            ->assertRedirect(route('payments.history'))
            ->assertSessionHas('success');

        $purchase->refresh();
        $this->assertSame('50.00', (string) $purchase->paid_amount);
        $this->assertSame('150.00', (string) $purchase->due_amount);
        $this->assertSame('partial', $purchase->payment_status);

        $payment = $purchase->payments()->firstOrFail();
        $this->assertSame('PAY-00001', $payment->transaction_number);
        $this->assertSame('bank_transfer', $payment->method);
        $this->assertSame(950.0, app(CashAccountService::class)->balance($bank));

        $summary = app(PartyLedgerService::class)->summary($supplier->fresh());
        $this->assertSame(50.0, $summary['total_paid']);
        $this->assertSame(450.0, $summary['current_payable']); // 300 opening + 150 due
    }

    public function test_full_supplier_payment_marks_invoice_paid(): void
    {
        $supplier = $this->party(Party::TYPE_SUPPLIER, 'Full Pay Supplier');
        $purchase = $this->purchase($supplier, 200);
        $bank = CashAccount::create([
            'account_name' => 'Full Bank', 'account_type' => 'bank',
            'opening_balance' => 500, 'status' => 'active',
        ]);

        $this->post(route('payments.outgoing.store'), $this->paymentData($supplier, 200, [$purchase], $bank))
            ->assertSessionHasNoErrors();

        $purchase->refresh();
        $this->assertSame('paid', $purchase->payment_status);
        $this->assertSame('0.00', (string) $purchase->due_amount);
    }

    public function test_payments_cannot_exceed_outstanding_or_misallocate(): void
    {
        $customer = $this->party(Party::TYPE_CUSTOMER, 'Limit Customer');
        $sale = $this->sale($customer, 200);

        $over = $this->receiptData($customer, 250, [$sale]);
        $this->post(route('payments.receipts.store'), $over)->assertSessionHasErrors('allocations');

        $mismatch = $this->receiptData($customer, 100, [$sale]);
        $mismatch['allocations'][$sale->id] = 50;
        $this->post(route('payments.receipts.store'), $mismatch)->assertSessionHasErrors('allocations');

        $this->assertSame(0, $sale->payments()->count());
        $this->assertSame('200.00', (string) $sale->fresh()->due_amount);
    }

    public function test_supplier_payment_cannot_exceed_account_balance(): void
    {
        $supplier = $this->party(Party::TYPE_SUPPLIER, 'Poor Supplier');
        $purchase = $this->purchase($supplier, 200);
        $bank = CashAccount::create([
            'account_name' => 'Empty Bank', 'account_type' => 'bank',
            'opening_balance' => 10, 'status' => 'active',
        ]);

        $this->post(route('payments.outgoing.store'), $this->paymentData($supplier, 50, [$purchase], $bank))
            ->assertSessionHasErrors('account_id');

        $this->assertSame(0, $purchase->payments()->count());
    }

    public function test_party_types_and_inactive_accounts_are_validated(): void
    {
        $supplier = $this->party(Party::TYPE_SUPPLIER, 'Wrong Type Supplier');
        $customer = $this->party(Party::TYPE_CUSTOMER, 'Valid Customer');
        $sale = $this->sale($customer, 200);

        $this->post(route('payments.receipts.store'), $this->receiptData($supplier, 50, [$sale]))
            ->assertSessionHasErrors('party_id');

        $inactive = CashAccount::create([
            'account_name' => 'Inactive Cash', 'account_type' => 'cash',
            'opening_balance' => 100, 'status' => 'inactive',
        ]);
        $this->post(route('payments.receipts.store'), $this->receiptData(
            $customer,
            50,
            [$sale],
            $inactive
        ))->assertSessionHasErrors('account_id');
    }

    public function test_transaction_numbers_are_unique_and_history_filters_work(): void
    {
        $customer = $this->party(Party::TYPE_CUSTOMER, 'History Customer');
        $sale = $this->sale($customer, 200);
        $first = $this->post(route('payments.receipts.store'), $this->receiptData($customer, 50, [$sale]));
        $second = $this->post(route('payments.receipts.store'), $this->receiptData($customer, 50, [$sale]));

        $first->assertSessionHasNoErrors();
        $second->assertSessionHasNoErrors();

        $numbers = \App\Models\SalePayment::query()->pluck('transaction_number');
        $this->assertSame(['RCP-00001', 'RCP-00002'], $numbers->all());

        $history = $this->get(route('payments.history'));
        $history->assertOk()->assertSee('assets/js/payments.js', false)->assertSee('RCP-00001');

        $this->get(route('payments.history', ['search' => 'History Customer']))
            ->assertSee('RCP-00001')->assertSee('RCP-00002');
        $this->get(route('payments.history', ['type' => 'paid']))
            ->assertDontSee('RCP-00001');
        $this->get(route('payments.history', ['method' => 'cheque']))
            ->assertSee('No transactions found');
        $this->get(route('payments.history', ['from' => '2026-12-05']))->assertDontSee('RCP-00001');
    }

    public function test_bank_account_management_and_safe_deletion(): void
    {
        $this->post(route('payments.accounts.store'), [
            'account_name' => 'Savings Bank', 'account_type' => 'bank',
            'opening_balance' => 500, 'account_number' => '12345',
            'bank_name' => 'Trade Bank', 'status' => 'active',
        ])->assertSessionHasNoErrors()->assertRedirect(route('payments.accounts.index'));

        $this->assertDatabaseHas('cash_accounts', ['account_name' => 'Savings Bank', 'account_type' => 'bank']);

        $dashboard = $this->get(route('payments.dashboard'));
        $dashboard->assertSee('Bank Balance');

        $account = CashAccount::query()->where('account_name', 'Savings Bank')->firstOrFail();
        $this->delete(route('payments.accounts.destroy', $account))->assertSessionHas('success');
        $this->assertDatabaseMissing('cash_accounts', ['id' => $account->id]);

        // Linked accounts cannot be deleted.
        $supplier = $this->party(Party::TYPE_SUPPLIER, 'Delete Guard Supplier');
        $purchase = $this->purchase($supplier, 200);
        $linked = CashAccount::create([
            'account_name' => 'Linked Bank', 'account_type' => 'bank',
            'opening_balance' => 1000, 'status' => 'active',
        ]);
        $this->post(route('payments.outgoing.store'), $this->paymentData($supplier, 50, [$purchase], $linked))
            ->assertSessionHasNoErrors();
        $this->delete(route('payments.accounts.destroy', $linked))->assertSessionHas('error');
        $this->assertDatabaseHas('cash_accounts', ['id' => $linked->id]);
    }

    public function test_unauthorized_access_is_blocked_when_public_workspace_is_disabled(): void
    {
        auth()->logout();
        $this->get(route('payments.dashboard'))->assertRedirect(route('login'));
        $this->get(route('payments.history'))->assertRedirect(route('login'));
        $this->get(route('payments.receipts.create'))->assertRedirect(route('login'));
        $this->get(route('payments.accounts.index'))->assertRedirect(route('login'));

        $user = User::create([
            'name' => 'Admin',
            'email' => 'payment-admin@example.test',
            'password' => bcrypt('secret123'),
        ]);

        $this->actingAs($user)->get(route('payments.dashboard'))->assertOk();
    }

    public function test_payment_styles_include_responsive_breakpoints(): void
    {
        $css = (string) file_get_contents(public_path('assets/css/payments.css'));

        $this->assertStringContainsString('@media (max-width: 767px)', $css);
        $this->assertStringContainsString('@media (max-width: 575px)', $css);
        $this->assertStringContainsString('.payment-table', $css);
    }

    public function test_advance_supplier_payment_can_be_recorded_without_any_bill(): void
    {
        $supplier = $this->party(Party::TYPE_SUPPLIER, 'Advance Supplier', 0, 500);
        $bank = CashAccount::create([
            'account_name' => 'Advance Bank',
            'account_type' => 'bank',
            'opening_balance' => 1000,
            'status' => 'active',
        ]);

        $this->post(route('payments.outgoing.store'), [
            'party_id' => $supplier->id,
            'payment_date' => '2026-12-22',
            'amount' => 300,
            'method' => 'bank_transfer',
            'account_id' => $bank->id,
            'reference' => 'ADV-001',
            'is_advance' => 1,
        ])->assertRedirect(route('payments.history'))
            ->assertSessionHas('success');

        $payment = \App\Models\PurchasePayment::latest('id')->firstOrFail();
        $this->assertNull($payment->purchase_id);
        $this->assertSame('300.00', (string) $payment->amount);
        $this->assertSame(700.0, app(CashAccountService::class)->balance($bank));

        $summary = app(PartyLedgerService::class)->summary($supplier->fresh());
        $this->assertSame(300.0, $summary['total_paid']);
        $this->assertSame(200.0, $summary['current_payable']);

        $this->get(route('reports.show', 'party-outstanding'))
            ->assertOk()
            ->assertSee('Advance Supplier')
            ->assertSee('200.00');
    }

    public function test_advance_customer_receipt_can_be_recorded_without_any_bill(): void
    {
        $customer = $this->party(Party::TYPE_CUSTOMER, 'Advance Customer', 600);
        $bank = CashAccount::create([
            'account_name' => 'Receipt Bank',
            'account_type' => 'bank',
            'opening_balance' => 1000,
            'status' => 'active',
        ]);

        $this->post(route('payments.receipts.store'), [
            'party_id' => $customer->id,
            'payment_date' => '2026-12-22',
            'amount' => 250,
            'method' => 'bank_transfer',
            'account_id' => $bank->id,
            'reference' => 'ADV-RCP-01',
            'is_advance' => 1,
        ])->assertRedirect(route('payments.history'))
            ->assertSessionHas('success');

        $receipt = \App\Models\SalePayment::latest('id')->firstOrFail();
        $this->assertNull($receipt->sale_id);
        $this->assertSame('250.00', (string) $receipt->amount);
        $this->assertSame(1250.0, app(CashAccountService::class)->balance($bank));

        $summary = app(PartyLedgerService::class)->summary($customer->fresh());
        $this->assertSame(250.0, $summary['total_received']);
        $this->assertSame(350.0, $summary['current_receivable']);

        $this->get(route('reports.show', 'party-outstanding'))
            ->assertOk()
            ->assertSee('Advance Customer')
            ->assertSee('350.00');
    }
}
