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
}

