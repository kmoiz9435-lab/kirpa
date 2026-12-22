<?php

namespace App\Services;

use App\Models\BrokerPayment;
use App\Models\CashAccount;
use App\Models\PurchasePayment;
use App\Models\SalePayment;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Account balances are derived from the payment records already owned by the
 * Sales, Purchase, Expense, and Broker modules. There is no separate ledger to keep in sync.
 */
class CashAccountService
{
    public function balance(CashAccount $account): float
    {
        $received = (float) $this->activeReceipts()->where('account_id', $account->id)->sum('amount');
        $paid = (float) $this->activePayments()->where('account_id', $account->id)->sum('amount');

        return round((float) $account->opening_balance + $received - $paid - $this->activeExpenses($account) - $this->activeBrokerPayments($account), 2);
    }

    /** Expense Management: active expenses paid from this account reduce its balance; cancelled excluded. */
    private function activeExpenses(CashAccount $account): float
    {
        if (! Schema::hasTable('expenses')) {
            return 0.0;
        }

        return (float) \App\Models\Expense::query()
            ->where('account_id', $account->id)
            ->where('status', \App\Models\Expense::STATUS_ACTIVE)
            ->sum('amount');
    }

    /** Completed broker payouts reduce the selected cash/bank account balance; cancelled excluded. */
    private function activeBrokerPayments(CashAccount $account): float
    {
        if (! Schema::hasTable('broker_payments')) {
            return 0.0;
        }

        return (float) BrokerPayment::query()
            ->where('account_id', $account->id)
            ->where('status', BrokerPayment::STATUS_COMPLETED)
            ->sum('amount');
    }

    /** Payments belonging to cancelled invoices are reversed and must not move cash. */
    private function activeReceipts()
    {
        return SalePayment::query()->where(function ($q) {
            $q->whereNull('sale_id')
                ->orWhereHas('sale', fn ($query) => $query->where('status', 'confirmed'));
        });
    }

    private function activePayments()
    {
        return PurchasePayment::query()->where(function ($q) {
            $q->whereNull('purchase_id')
                ->orWhereHas('purchase', fn ($query) => $query->where('status', 'confirmed'));
        });
    }

    public function assertCanDebit(CashAccount $account, float $amount): void
    {
        if ($account->status !== CashAccount::STATUS_ACTIVE) {
            throw ValidationException::withMessages([
                'account_id' => 'This account is inactive.',
            ]);
        }

        if ($this->balance($account) + 0.001 < $amount) {
            throw ValidationException::withMessages([
                'account_id' => 'Insufficient balance in '.$account->account_name.'. Available: '.number_format($this->balance($account), 2).'.',
            ]);
        }
    }

    public function totals(): array
    {
        $received = (float) $this->activeReceipts()->sum('amount');
        $paid = (float) $this->activePayments()->sum('amount');
        $openings = (float) CashAccount::query()->sum('opening_balance');

        $bankAccounts = CashAccount::query()->where('account_type', CashAccount::TYPE_BANK)->get();
        $bankBalance = $bankAccounts->sum(fn (CashAccount $account) => $this->balance($account));

        $cashAccounts = CashAccount::query()->where('account_type', CashAccount::TYPE_CASH)->get();
        $cashBalance = $cashAccounts->sum(fn (CashAccount $account) => $this->balance($account));

        $brokerPaid = Schema::hasTable('broker_payments')
            ? (float) BrokerPayment::query()->where('status', BrokerPayment::STATUS_COMPLETED)->sum('amount')
            : 0.0;

        $today = now()->toDateString();
        $todayCount = $this->activeReceipts()->whereDate('payment_date', $today)->count()
            + $this->activePayments()->whereDate('payment_date', $today)->count()
            + (Schema::hasTable('broker_payments')
                ? BrokerPayment::query()->where('status', BrokerPayment::STATUS_COMPLETED)->whereDate('payment_date', $today)->count()
                : 0);

        return [
            'cash_in' => round($received, 2),
            'cash_out' => round($paid + $brokerPaid, 2),
            // Cash and bank are separate books; balance is their combined position.
            'cash_balance' => round($cashBalance, 2),
            'balance' => round($cashBalance + $bankBalance, 2),
            'receipts' => round($received, 2),
            'supplier_payments' => round($paid, 2),
            'broker_payments' => round($brokerPaid, 2),
            'bank_balance' => round($bankBalance, 2),
            'has_bank_accounts' => $bankAccounts->isNotEmpty(),
            'today_transactions' => $todayCount,
        ];
    }
}
