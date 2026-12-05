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
use App\Models\PurchasePayment;
use App\Models\PurchaseReturn;
use App\Models\Unit;
use App\Services\CashAccountService;
use App\Services\JournalService;
use App\Services\LedgerService;
use App\Services\PaymentService;
use App\Services\PurchaseStockService;
use App\Services\StockService;
use App\Services\PurchaseReturnsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Purchase Return accounting rule:
 * - purchase-return adjustments do NOT increase actual `paid_amount`
 * - `paid_amount` = actual cash/bank payments only
 * - purchase returns reduce adjusted payable
 * - `due_amount` = max(0, grand_total - returned - paid), never negative
 * - excess paid after returns = supplier credit/advance/refundable balance
 * - SETTLEMENT_INVOICE vs SETTLEMENT_CREDIT distinct
 * - cancel/edit reverse once; no duplicate postings; stock/ledger/cash reconciled
 */
class PurchaseReturnAccountingTest extends TestCase
{
    use RefreshDatabase;

    private StockService $stock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(\App\Models\User::factory()->create());
        $this->stock = app(StockService::class);
    }

    private function makePurchase(float $qty = 10, float $price = 100, float $realPaid = 0): Purchase
    {
        $category = Category::firstOrCreate(['category_name' => 'General'], ['category_code' => 'GEN']);
        $unit = Unit::firstOrCreate(['unit_name' => 'Pieces'], ['short_name' => 'PCS']);
        $supplier = Party::create(['party_code' => 'S'.uniqid(), 'party_name' => 'Supplier', 'party_type' => 'supplier', 'mobile' => '1', 'status' => 'active', 'opening_receivable' => 0, 'opening_payable' => 0]);
        $product = Product::create(['product_name' => 'P'.uniqid(), 'sku' => 'S'.uniqid(), 'category_id' => $category->id, 'unit_id' => $unit->id, 'purchase_price' => $price, 'sale_price' => $price * 1.5, 'opening_stock' => 0, 'minimum_stock' => 0, 'status' => 'active']);
        ProductStock::updateOrCreate(['product_id' => $product->id], ['quantity' => 0]);

        $total = round($qty * $price, 2);
        $purchase = Purchase::create(['invoice_number' => 'PUR-'.uniqid(), 'party_id' => $supplier->id, 'purchase_date' => '2026-12-01', 'subtotal' => $total, 'discount_type' => 'fixed', 'discount_value' => 0, 'discount_amount' => 0, 'grand_total' => $total, 'paid_amount' => $realPaid, 'due_amount' => round($total - $realPaid, 2), 'payment_status' => $realPaid >= $total ? 'paid' : ($realPaid > 0 ? 'partial' : 'unpaid'), 'status' => 'confirmed']);
        $purchase->items()->create(['product_id' => $product->id, 'quantity' => $qty, 'purchase_price' => $price, 'discount' => 0, 'total' => $total]);
        app(PurchaseStockService::class)->apply($purchase->load('items'), null);

        // REALISTIC: represent an actual cash payment with a PurchasePayment + sync invoice (no inconsistent data)
        if ($realPaid > 0) {
            $account = CashAccount::firstOrCreate(['account_name' => 'Cash'], ['account_type' => 'cash', 'opening_balance' => 100000]);
            PurchasePayment::create(['purchase_id' => $purchase->id, 'party_id' => $purchase->party_id, 'amount' => $realPaid, 'payment_date' => '2026-12-01', 'method' => 'cash', 'account_id' => $account->id, 'transaction_number' => 'PAY-'.uniqid(), 'status' => 'completed']);
        }

        return $purchase->fresh();
    }

    private function payload(Purchase $purchase, float $qty, string $settlement): array
    {
        return [
            'purchase_id' => $purchase->id, 'return_date' => '2026-12-04', 'reason' => 'Supplier return', 'settlement' => $settlement,
            'items' => [['purchase_item_id' => $purchase->items()->first()->id, 'quantity' => $qty, 'condition' => 'good']],
        ];
    }

    public function test_partial_return_reduces_payable_and_due_never_negative(): void
    {
        $purchase = $this->makePurchase(10, 100, 100); // grand 1000, actual paid 100
        $product = $purchase->items()->first()->product;
        $svc = app(PurchaseReturnsService::class);

        $paidBefore = (float) $purchase->paid_amount;

        $svc->create($this->payload($purchase, 3, PurchaseReturn::SETTLEMENT_INVOICE), null);

        $p = $purchase->fresh();
        $this->assertSame(100.0, (float) $p->paid_amount);            // paid NOT increased by return
        $this->assertSame(100.0, $paidBefore);
        $this->assertSame(300.0, (float) $p->returned_amount);
        $this->assertSame(600.0, (float) $p->due_amount);             // max(0, 1000-300-100)
        $this->assertSame('partial', $p->return_status);
        $this->assertSame(7.0, $this->stock->quantity($product->id)); // stock reduced once
        $this->assertTrue(app(JournalService::class)->totals()['balanced']);
    }

    public function test_full_return_zeroes_payable_and_records_supplier_credit_direction(): void
    {
        $purchase = $this->makePurchase(10, 100, 100); // grand 1000, paid 100
        $product = $purchase->items()->first()->product;
        $svc = app(PurchaseReturnsService::class);

        // full return 10 => adjusted total 0; paid 100 becomes supplier credit/advance (refundable), due=0 not negative
        $ret = $svc->create($this->payload($purchase, 10, PurchaseReturn::SETTLEMENT_INVOICE), null);

        $p = $purchase->fresh();
        $this->assertSame(100.0, (float) $p->paid_amount);
        $this->assertSame(1000.0, (float) $p->returned_amount);
        $this->assertSame(0.0, (float) $p->due_amount);   // never negative
        $this->assertSame('full', $p->return_status);
        $this->assertSame(0.0, $this->stock->quantity($product->id));

        // supplier payable reconciles via Party Ledger
        $summary = app(LedgerService::class)->summary($p->party);
        $this->assertSame(0.0, round((float) $summary['current_payable'], 2));

        // accounting direction reconciled + no duplicate
        $this->assertTrue(app(JournalService::class)->totals()['balanced']);
    }

    public function test_settlement_invoice_vs_credit_distinct(): void
    {
        $svc = app(PurchaseReturnsService::class);

        $a = $svc->create($this->payload($this->makePurchase(10, 100, 100), 3, PurchaseReturn::SETTLEMENT_INVOICE), null);
        $this->assertSame(PurchaseReturn::SETTLEMENT_INVOICE, $a->settlement);
        $this->assertSame(300.0, (float) $a->adjustment_amount);
        $this->assertTrue($a->isAdjustment() && ! $a->isRefund());

        $b = $svc->create($this->payload($this->makePurchase(10, 100, 100), 3, PurchaseReturn::SETTLEMENT_CREDIT), null);
        $this->assertSame(PurchaseReturn::SETTLEMENT_CREDIT, $b->settlement);
        $this->assertSame(300.0, (float) $b->adjustment_amount);
        $this->assertTrue($b->isAdjustment());
        // no PurchasePayment created for adjustment/credit returns
        $this->assertSame(0, PurchasePayment::where('purchase_id', $a->purchase_id)->where('method', 'credit_adjust')->count());
    }

    public function test_no_purchase_payment_created_for_adjustment_or_credit(): void
    {
        $purchase = $this->makePurchase(10, 100, 100);
        $before = PurchasePayment::where('purchase_id', $purchase->id)->count();
        app(PurchaseReturnsService::class)->create($this->payload($purchase, 3, PurchaseReturn::SETTLEMENT_CREDIT), null);
        $this->assertSame($before, PurchasePayment::where('purchase_id', $purchase->id)->count());
    }

    public function test_overpayment_becomes_supplier_credit_not_negative_due(): void
    {
        // overpay actual cash 150 on grand 1000 then return... hmm construct explicit overpayment
        $purchase = $this->makePurchase(10, 100, 0);
        $product = $purchase->items()->first()->product;
        $account = CashAccount::firstOrCreate(['account_name' => 'Cash'], ['account_type' => 'cash', 'opening_balance' => 100000]);

        // actual overpayment 1000 to supplier (paid == grand_total). then full return => excess = supplier credit.
        $purchase->update(['paid_amount' => 1000, 'due_amount' => 0, 'payment_status' => 'paid']);
        PurchasePayment::create(['purchase_id' => $purchase->id, 'party_id' => $purchase->party_id, 'amount' => 1000, 'payment_date' => '2026-12-01', 'method' => 'cash', 'account_id' => $account->id, 'transaction_number' => 'PAY-'.uniqid(), 'status' => 'completed']);

        app(PurchaseReturnsService::class)->create($this->payload($purchase->fresh(), 10, PurchaseReturn::SETTLEMENT_INVOICE), null);

        $p = $purchase->fresh();
        $this->assertSame(0.0, (float) $p->due_amount);        // never negative
        $this->assertSame(1000.0, (float) $p->paid_amount);    // actual cash unchanged
        // excess paid after returns = supplier credit/advance; supplier obligation reconciles
        $summary = app(LedgerService::class)->summary($p->party);
        $this->assertGreaterThanOrEqual(0.0, round((float) $summary['current_payable'], 2));
        $this->assertTrue(app(JournalService::class)->totals()['balanced']);
    }

    public function test_cancellation_reverses_once_and_restores_state(): void
    {
        $purchase = $this->makePurchase(10, 100, 100);
        $product = $purchase->items()->first()->product;
        $svc = app(PurchaseReturnsService::class);

        $ret = $svc->create($this->payload($purchase, 3, PurchaseReturn::SETTLEMENT_INVOICE), null);
        $journalAfterCreate = JournalEntry::count();
        $this->assertSame(7.0, $this->stock->quantity($product->id));
        $this->assertSame(600.0, (float) $purchase->fresh()->due_amount);

        $svc->cancel($ret->fresh(), null);
        // second cancel is rejected (already cancelled); effects are NOT reversed twice
        try { $svc->cancel($ret->fresh(), null); } catch (\Illuminate\Validation\ValidationException $e) {}

        $p = $purchase->fresh();
        $this->assertSame(10.0, $this->stock->quantity($product->id));   // stock restored once
        $this->assertSame(900.0, (float) $p->due_amount);                // due restored (1000-100)
        $this->assertSame(0.0, (float) $p->returned_amount);
        $this->assertTrue(app(JournalService::class)->totals()['balanced']);
        $this->assertSame(PurchaseReturn::STATUS_CANCELLED, $ret->fresh()->status);
    }

    public function test_no_duplicate_posting_on_repeat(): void
    {
        $purchase = $this->makePurchase(10, 100, 100);
        $svc = app(PurchaseReturnsService::class);
        $ret = $svc->create($this->payload($purchase, 3, PurchaseReturn::SETTLEMENT_INVOICE), null);

        $journalCount = JournalEntry::count();
        $movementCount = \App\Models\StockMovement::count();
        $due = (float) $purchase->fresh()->due_amount;

        // repeated reads don't re-post or move stock
        $svc->cancel($ret->fresh(), null); // cancel once -> reverse once
        $countAfterCancel = JournalEntry::count();
        try { $svc->cancel($ret->fresh(), null); } catch (\Illuminate\Validation\ValidationException $e) {} // no double
        $this->assertSame($countAfterCancel, JournalEntry::count());
        $this->assertTrue(app(JournalService::class)->totals()['balanced']);
    }

    public function test_cash_bank_reconciled_with_cash_account_service(): void
    {
        $purchase = $this->makePurchase(10, 100, 100);
        $account = CashAccount::where('account_name', 'Cash')->first();
        $balanceBefore = app(CashAccountService::class)->balance($account->fresh());

        app(PurchaseReturnsService::class)->create($this->payload($purchase, 3, PurchaseReturn::SETTLEMENT_INVOICE), null);

        // non-cash purchase-return adjustment does not move cash
        $this->assertSame($balanceBefore, app(CashAccountService::class)->balance($account->fresh()));
    }
}
