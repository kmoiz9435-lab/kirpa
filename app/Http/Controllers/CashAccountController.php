<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCashAccountRequest;
use App\Http\Requests\UpdateCashAccountRequest;
use App\Models\BrokerPayment;
use App\Models\CashAccount;
use App\Models\PurchasePayment;
use App\Models\SalePayment;
use App\Services\CashAccountService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CashAccountController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly CashAccountService $accounts)
    {
    }

    public function index(): View
    {
        $this->authorize('viewAny', CashAccount::class);

        $accounts = CashAccount::query()->orderBy('account_name')->get()
            ->map(fn (CashAccount $account) => ['account' => $account, 'balance' => $this->accounts->balance($account)]);

        return view('payments.accounts.index', ['accounts' => $accounts]);
    }

    public function create(): View
    {
        $this->authorize('create', CashAccount::class);

        return view('payments.accounts.create', ['account' => new CashAccount(['status' => CashAccount::STATUS_ACTIVE])]);
    }

    public function store(StoreCashAccountRequest $request): RedirectResponse
    {
        $this->authorize('create', CashAccount::class);

        CashAccount::create($request->validated());

        return redirect()->route('payments.accounts.index')->with('success', 'Cash/bank account was created.');
    }

    public function edit(CashAccount $account): View
    {
        $this->authorize('update', $account);

        return view('payments.accounts.edit', ['account' => $account]);
    }

    public function update(UpdateCashAccountRequest $request, CashAccount $account): RedirectResponse
    {
        $this->authorize('update', $account);

        $account->update($request->validated());

        return redirect()->route('payments.accounts.index')->with('success', 'Cash/bank account was updated.');
    }

    public function destroy(CashAccount $account): RedirectResponse
    {
        $this->authorize('delete', $account);

        $used = SalePayment::query()->where('account_id', $account->id)->exists()
            || PurchasePayment::query()->where('account_id', $account->id)->exists()
            || (Schema::hasTable('broker_payments') && BrokerPayment::query()->where('account_id', $account->id)->exists());

        if ($used) {
            return redirect()->route('payments.accounts.index')->with(
                'error',
                'This account cannot be deleted because payments are linked to it. Set it to inactive instead.'
            );
        }

        DB::transaction(fn () => $account->delete());

        return redirect()->route('payments.accounts.index')->with('success', 'Cash/bank account was deleted.');
    }

    public function toggle(CashAccount $account): RedirectResponse
    {
        $newStatus = $account->status === 'active' ? 'inactive' : 'active';
        $account->update(['status' => $newStatus]);

        return redirect()->route('payments.accounts.index')->with(
            'success',
            'Account "' . $account->name . '" is now ' . $newStatus . '.'
        );
    }

    public function ledger(CashAccount $account, Request $request): View
    {
        $from = $request->input('from');
        $to = $request->input('to');

        $rows = collect();

        foreach (\App\Models\SalePayment::query()->where('account_id', $account->id)->with('party')->get() as $p) {
            if (($p->status ?? 'active') === 'cancelled') continue;
            $rows->push([
                'date' => $p->payment_date?->format('Y-m-d') ?? $p->created_at->format('Y-m-d'),
                'ref' => $p->receipt_number ?? $p->voucher_number ?? $p->payment_number ?? ('RCP-' . str_pad((string) $p->id, 5, '0', STR_PAD_LEFT)),
                'type' => 'Receipt',
                'party' => $p->party?->party_name ?? '—',
                'notes' => $p->notes ?? '',
                'in' => (float) $p->amount,
                'out' => 0.0,
            ]);
        }

        foreach (\App\Models\PurchasePayment::query()->where('account_id', $account->id)->with('party')->get() as $p) {
            if (($p->status ?? 'active') === 'cancelled') continue;
            $rows->push([
                'date' => $p->payment_date?->format('Y-m-d') ?? $p->created_at->format('Y-m-d'),
                'ref' => $p->payment_number ?? $p->voucher_number ?? ('PAY-' . str_pad((string) $p->id, 5, '0', STR_PAD_LEFT)),
                'type' => 'Supplier Payment',
                'party' => $p->party?->party_name ?? '—',
                'notes' => $p->notes ?? '',
                'in' => 0.0,
                'out' => (float) $p->amount,
            ]);
        }

        foreach (\App\Models\BrokerPayment::query()->where('account_id', $account->id)->with('broker')->get() as $p) {
            if (($p->status ?? 'active') === 'cancelled') continue;
            $rows->push([
                'date' => $p->payment_date?->format('Y-m-d') ?? $p->created_at->format('Y-m-d'),
                'ref' => $p->payment_number ?? $p->voucher_number ?? ('BRK-' . str_pad((string) $p->id, 5, '0', STR_PAD_LEFT)),
                'type' => 'Broker Payout',
                'party' => $p->broker?->broker_name ?? '—',
                'notes' => $p->notes ?? '',
                'in' => 0.0,
                'out' => (float) $p->amount,
            ]);
        }

        $rows = $rows->sortBy('date')->values();

        if ($from) {
            $rows = $rows->filter(fn ($r) => $r['date'] >= $from)->values();
        }
        if ($to) {
            $rows = $rows->filter(fn ($r) => $r['date'] <= $to)->values();
        }

        $running = (float) $account->opening_balance;
        $totalIn = 0.0;
        $totalOut = 0.0;
        $ledgerRows = $rows->map(function ($r) use (&$running, &$totalIn, &$totalOut) {
            $running += $r['in'] - $r['out'];
            $totalIn += $r['in'];
            $totalOut += $r['out'];
            $r['balance'] = $running;
            return $r;
        });

        return view('payments.accounts.ledger', [
            'account' => $account,
            'rows' => $ledgerRows,
            'from' => $from,
            'to' => $to,
            'totalIn' => $totalIn,
            'totalOut' => $totalOut,
            'closingBalance' => $running,
        ]);
    }
}

