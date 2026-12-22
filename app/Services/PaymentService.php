<?php

namespace App\Services;

use App\Models\CashAccount;
use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\Purchase;
use App\Models\PurchasePayment;
use App\Models\Sale;
use App\Models\SalePayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Writes payments into the existing sale_payments / purchase_payments tables,
 * updates the linked invoice's paid amount, due amount and payment status,
 * and posts balanced double-entry journals via JournalService.
 */
class PaymentService
{
    public function __construct(
        private readonly CashAccountService $accounts,
        private readonly JournalService $journals,
    ) {
    }

    /** @return SalePayment[] */
    public function receive(array $data): array
    {
        $account = CashAccount::query()->findOrFail((int) $data['account_id']);
        $amount = round((float) $data['amount'], 2);

        return DB::transaction(function () use ($data, $account, $amount) {
            $payments = [];

            if (! empty($data['is_advance'])) {
                $payment = SalePayment::create([
                    'sale_id' => null,
                    'party_id' => (int) $data['party_id'],
                    'amount' => $amount,
                    'payment_date' => $data['payment_date'],
                    'method' => $data['method'],
                    'reference' => $data['reference'] ?? null,
                    'notes' => trim((string) ($data['notes'] ?? '')) ?: 'Advance receipt',
                    'transaction_number' => $this->nextNumber('sale_payments', 'RCP'),
                    'account_id' => $account->id,
                    'status' => 'completed',
                ]);

                $this->postSalePaymentJournal($payment, $account, 'Advance');
                $payments[] = $payment;

                return $payments;
            }

            foreach ($this->allocations($data) as $saleId => $allocated) {
                $sale = Sale::query()->whereKey($saleId)->lockForUpdate()->firstOrFail();
                $outstanding = round((float) $sale->grand_total - (float) $sale->paid_amount, 2);

                if ($allocated > $outstanding + 0.001) {
                    throw ValidationException::withMessages([
                        'allocations' => 'Payment on invoice '.$sale->invoice_number.' exceeds its outstanding amount ('.number_format($outstanding, 2).').',
                    ]);
                }

                $newPaid = round((float) $sale->paid_amount + $allocated, 2);
                $sale->update([
                    'paid_amount' => $newPaid,
                    'due_amount' => round((float) $sale->grand_total - $newPaid, 2),
                    'payment_status' => $this->status($sale, $newPaid),
                ]);

                $payment = SalePayment::create([
                    'sale_id' => $sale->id,
                    'party_id' => $sale->party_id,
                    'amount' => $allocated,
                    'payment_date' => $data['payment_date'],
                    'method' => $data['method'],
                    'reference' => $data['reference'] ?? null,
                    'notes' => $data['notes'] ?? null,
                    'transaction_number' => $this->nextNumber('sale_payments', 'RCP'),
                    'account_id' => $account->id,
                    'status' => 'completed',
                ]);

                $this->postSalePaymentJournal($payment, $account, $sale->invoice_number);
                $payments[] = $payment;
            }

            return $payments;
        });
    }

    /** @return PurchasePayment[] */
    public function pay(array $data): array
    {
        $account = CashAccount::query()->findOrFail((int) $data['account_id']);
        $amount = round((float) $data['amount'], 2);
        $this->accounts->assertCanDebit($account, $amount);

        return DB::transaction(function () use ($data, $account, $amount) {
            $payments = [];

            if (! empty($data['is_advance'])) {
                $payment = PurchasePayment::create([
                    'purchase_id' => null,
                    'party_id' => (int) $data['party_id'],
                    'amount' => $amount,
                    'payment_date' => $data['payment_date'],
                    'method' => $data['method'],
                    'reference' => $data['reference'] ?? null,
                    'notes' => trim((string) ($data['notes'] ?? '')) ?: 'Advance payment',
                    'transaction_number' => $this->nextNumber('purchase_payments', 'PAY'),
                    'account_id' => $account->id,
                    'status' => 'completed',
                ]);

                $this->postPurchasePaymentJournal($payment, $account, 'Advance');
                $payments[] = $payment;

                return $payments;
            }

            foreach ($this->allocations($data) as $purchaseId => $allocated) {
                $purchase = Purchase::query()->whereKey($purchaseId)->lockForUpdate()->firstOrFail();
                $outstanding = round((float) $purchase->grand_total - (float) $purchase->paid_amount, 2);

                if ($allocated > $outstanding + 0.001) {
                    throw ValidationException::withMessages([
                        'allocations' => 'Payment on invoice '.$purchase->invoice_number.' exceeds its outstanding amount ('.number_format($outstanding, 2).').',
                    ]);
                }

                $newPaid = round((float) $purchase->paid_amount + $allocated, 2);
                $purchase->update([
                    'paid_amount' => $newPaid,
                    'due_amount' => round((float) $purchase->grand_total - $newPaid, 2),
                    'payment_status' => $this->status($purchase, $newPaid),
                ]);

                $payment = PurchasePayment::create([
                    'purchase_id' => $purchase->id,
                    'party_id' => $purchase->party_id,
                    'amount' => $allocated,
                    'payment_date' => $data['payment_date'],
                    'method' => $data['method'],
                    'reference' => $data['reference'] ?? null,
                    'notes' => $data['notes'] ?? null,
                    'transaction_number' => $this->nextNumber('purchase_payments', 'PAY'),
                    'account_id' => $account->id,
                    'status' => 'completed',
                ]);

                $this->postPurchasePaymentJournal($payment, $account, $purchase->invoice_number);
                $payments[] = $payment;
            }

            return $payments;
        });
    }

    private function status($invoice, float $newPaid): string
    {
        $due = round((float) $invoice->grand_total - $newPaid, 2);

        if ($due <= 0) {
            return 'paid';
        }

        return $newPaid > 0 ? 'partial' : 'unpaid';
    }

    private function allocations(array $data): array
    {
        $allocations = [];

        foreach ($data['allocations'] ?? [] as $id => $amount) {
            $amount = round((float) $amount, 2);
            if ($amount > 0) {
                $allocations[(int) $id] = $amount;
            }
        }

        if ($allocations === []) {
            throw ValidationException::withMessages([
                'allocations' => 'Select at least one outstanding invoice and enter an amount.',
            ]);
        }

        if (abs(array_sum($allocations) - (float) $data['amount']) > 0.01) {
            throw ValidationException::withMessages([
                'allocations' => 'Allocated amounts must equal the payment amount.',
            ]);
        }

        return $allocations;
    }

    public function nextNumber(string $table, string $prefix): string
    {
        $number = 1;

        while (DB::table($table)->where('transaction_number', sprintf('%s-%05d', $prefix, $number))->exists()) {
            $number++;
        }

        return sprintf('%s-%05d', $prefix, $number);
    }

    public function postPurchasePaymentJournal(PurchasePayment $payment, CashAccount $account, ?string $invoiceNumber = null): ?JournalEntry
    {
        $amount = round((float) $payment->amount, 2);
        if ($amount <= 0) {
            return null;
        }

        $reference = 'purchase_payment:'.$payment->id;
        if ($existing = JournalEntry::query()->where('reference', $reference)->first()) {
            return $existing;
        }

        $payable = $this->chartAccountByCode('1300');
        $cashChart = $this->cashChartAccount($account);
        if (! $payable || ! $cashChart) {
            return null;
        }

        $invLabel = $invoiceNumber ? ' ('.$invoiceNumber.')' : '';

        return $this->journals->create([
            'entry_date' => $payment->payment_date?->toDateString() ?? now()->toDateString(),
            'description' => 'Supplier payment '.$payment->transaction_number.$invLabel,
            'reference' => $reference,
            'lines' => [
                [
                    'chart_account_id' => $payable->id,
                    'debit' => $amount,
                    'credit' => 0,
                    'description' => 'Supplier payment'.$invLabel,
                ],
                [
                    'chart_account_id' => $cashChart->id,
                    'debit' => 0,
                    'credit' => $amount,
                    'description' => 'Paid from '.$account->account_name,
                ],
            ],
        ], auth()->id());
    }

    public function postSalePaymentJournal(SalePayment $payment, CashAccount $account, ?string $invoiceNumber = null): ?JournalEntry
    {
        $amount = round((float) $payment->amount, 2);
        if ($amount <= 0) {
            return null;
        }

        $reference = 'sale_payment:'.$payment->id;
        if ($existing = JournalEntry::query()->where('reference', $reference)->first()) {
            return $existing;
        }

        $receivable = $this->chartAccountByCode('1200');
        $cashChart = $this->cashChartAccount($account);
        if (! $receivable || ! $cashChart) {
            return null;
        }

        $invLabel = $invoiceNumber ? ' ('.$invoiceNumber.')' : '';

        return $this->journals->create([
            'entry_date' => $payment->payment_date?->toDateString() ?? now()->toDateString(),
            'description' => 'Customer receipt '.$payment->transaction_number.$invLabel,
            'reference' => $reference,
            'lines' => [
                [
                    'chart_account_id' => $cashChart->id,
                    'debit' => $amount,
                    'credit' => 0,
                    'description' => 'Received into '.$account->account_name,
                ],
                [
                    'chart_account_id' => $receivable->id,
                    'debit' => 0,
                    'credit' => $amount,
                    'description' => 'Customer receipt'.$invLabel,
                ],
            ],
        ], auth()->id());
    }

    private function chartAccountByCode(string $code): ?ChartOfAccount
    {
        return ChartOfAccount::query()->where('code', $code)->where('status', 'active')->first();
    }

    private function cashChartAccount(CashAccount $account): ?ChartOfAccount
    {
        $name = trim((string) $account->account_name);
        if ($name !== '') {
            $byName = ChartOfAccount::query()
                ->where('status', 'active')
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->first();
            if ($byName) {
                return $byName;
            }
        }

        $fallbackCode = $account->account_type === CashAccount::TYPE_BANK ? '1100' : '1000';

        return $this->chartAccountByCode($fallbackCode);
    }
}
