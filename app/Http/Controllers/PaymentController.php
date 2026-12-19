<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePaymentRequest;
use App\Http\Requests\StoreReceiptRequest;
use App\Models\CashAccount;
use App\Models\Party;
use App\Models\Purchase;
use App\Models\PurchasePayment;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Services\CashAccountService;
use App\Services\PaymentReminderService;
use App\Services\PaymentService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class PaymentController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly CashAccountService $accounts,
        private readonly PaymentService $payments,
        private readonly PaymentReminderService $reminders,
    ) {
    }

    public function dashboard(): View
    {
        $this->authorize('viewAny', CashAccount::class);

        $accounts = CashAccount::query()->orderBy('account_name')->get()
            ->map(fn (CashAccount $account) => ['account' => $account, 'balance' => $this->accounts->balance($account)]);

        $recent = $this->transactions()
            ->sortByDesc('sort_date')
            ->take(10)
            ->values();

        return view('payments.dashboard', [
            'totals' => $this->accounts->totals(),
            'accounts' => $accounts,
            'recent' => $recent,
            'paymentReminders' => $this->reminders->dueReminders(7, null),
        ]);
    }

    public function dues(Request $request): View
    {
        $this->authorize('viewAny', CashAccount::class);

        $search = trim((string) $request->input('search', ''));
        $status = in_array($request->input('status'), ['overdue', 'due_today', 'upcoming'], true)
            ? $request->input('status')
            : null;
        $type = in_array($request->input('type'), ['payable', 'receivable'], true)
            ? $request->input('type')
            : null;
        $lookahead = $request->input('horizon') === 'all' ? 36500 : 7;

        $reminders = $this->reminders->dueReminders($lookahead, null);

        $rows = $reminders['items']->filter(function (array $item) use ($search, $status, $type) {
            if ($status && $item['status'] !== $status) {
                return false;
            }
            if ($type && $item['type'] !== $type) {
                return false;
            }
            if ($search !== '') {
                $haystack = strtolower($item['invoice_number'].' '.$item['party_name']);
                if (strpos($haystack, strtolower($search)) === false) {
                    return false;
                }
            }

            return true;
        })->values();

        $perPage = (int) config('payments.per_page', 15);
        $page = max(1, (int) $request->input('page', 1));
        $dues = new LengthAwarePaginator(
            $rows->forPage($page, $perPage),
            $rows->count(),
            $perPage,
            $page,
            ['path' => route('payments.dues')]
        );
        $dues->appends($request->except('page'));

        return view('payments.dues', [
            'dues' => $dues,
            'reminders' => $reminders,
            'filters' => [
                'search' => $search,
                'status' => $status,
                'type' => $type,
                'horizon' => $request->input('horizon') === 'all' ? 'all' : '7',
            ],
        ]);
    }

    public function history(Request $request): View
    {
        $this->authorize('viewAny', CashAccount::class);

        $search = trim((string) $request->input('search', ''));
        $type = in_array($request->input('type'), ['received', 'paid'], true) ? $request->input('type') : null;
        $method = trim((string) $request->input('method', ''));
        $accountId = $request->integer('account_id') ?: null;
        $from = $request->date('from')?->format('Y-m-d');
        $to = $request->date('to')?->format('Y-m-d');

        $rows = $this->transactions()
            ->filter(function (array $row) use ($search, $type, $method, $accountId, $from, $to) {
                if ($search && stripos($row['party'], $search) === false && stripos($row['number'], $search) === false && stripos($row['reference'] ?? '', $search) === false) {
                    return false;
                }
                if ($type && $row['type'] !== $type) return false;
                if ($method && $row['method'] !== $method) return false;
                if ($accountId && $row['account_id'] !== $accountId) return false;
                if ($from && $row['date'] < $from) return false;
                if ($to && $row['date'] > $to) return false;

                return true;
            })
            ->sortByDesc('sort_date')
            ->values();

        $perPage = (int) config('payments.per_page', 15);
        $page = max(1, (int) $request->input('page', 1));
        $history = new LengthAwarePaginator(
            $rows->forPage($page, $perPage),
            $rows->count(),
            $perPage,
            $page,
            ['path' => route('payments.history')]
        );
        $history->appends($request->except('page'));

        return view('payments.history', [
            'history' => $history,
            'accounts' => CashAccount::query()->orderBy('account_name')->get(['id', 'account_name']),
            'search' => $search,
            'type' => $type,
            'method' => $method,
            'accountId' => $accountId,
            'from' => $from,
            'to' => $to,
            'hasFilters' => $search !== '' || $type || $method !== '' || $accountId || $from || $to,
        ]);
    }

    public function receiptForm(): View
    {
        $this->authorize('create', CashAccount::class);

        return view('payments.receipt', [
            'parties' => Party::query()
                ->whereIn('party_type', [Party::TYPE_CUSTOMER, Party::TYPE_BOTH])
                ->where('status', Party::STATUS_ACTIVE)
                ->orderBy('party_name')->get(['id', 'party_name', 'party_code']),
            'accounts' => $this->activeAccounts(),
            'invoices' => Sale::query()->where('status', 'confirmed')->whereColumn('paid_amount', '<', 'grand_total')
                ->with('party')->orderBy('sale_date')->get(['id', 'party_id', 'invoice_number', 'sale_date', 'grand_total', 'paid_amount', 'due_amount']),
            'suggestedNumber' => $this->payments->nextNumber('sale_payments', 'RCP'),
            'methods' => $this->methods(),
        ]);
    }

    public function receive(StoreReceiptRequest $request): RedirectResponse
    {
        $this->authorize('create', CashAccount::class);

        $payments = $this->payments->receive($request->validated());
        $numbers = collect($payments)->pluck('transaction_number')->implode(', ');

        return redirect()->route('payments.history')
            ->with('success', 'Customer receipt '.$numbers.' was recorded successfully.');
    }

    public function paymentForm(): View
    {
        $this->authorize('create', CashAccount::class);

        return view('payments.make-payment', [
            'parties' => Party::query()
                ->whereIn('party_type', [Party::TYPE_SUPPLIER, Party::TYPE_BOTH])
                ->where('status', Party::STATUS_ACTIVE)
                ->orderBy('party_name')->get(['id', 'party_name', 'party_code']),
            'accounts' => $this->activeAccounts(),
            'invoices' => Purchase::query()->where('status', 'confirmed')->whereColumn('paid_amount', '<', 'grand_total')
                ->with('party')->orderBy('purchase_date')->get(['id', 'party_id', 'invoice_number', 'purchase_date', 'grand_total', 'paid_amount', 'due_amount']),
            'suggestedNumber' => $this->payments->nextNumber('purchase_payments', 'PAY'),
            'methods' => $this->methods(),
        ]);
    }

    public function makePayment(StorePaymentRequest $request): RedirectResponse
    {
        $this->authorize('create', CashAccount::class);

        $payments = $this->payments->pay($request->validated());
        $numbers = collect($payments)->pluck('transaction_number')->implode(', ');

        return redirect()->route('payments.history')
            ->with('success', 'Supplier payment '.$numbers.' was recorded successfully.');
    }

    private function transactions(): Collection
    {
        $received = SalePayment::query()->with(['party', 'account'])->get()
            ->map(fn (SalePayment $payment) => [
                'number' => $payment->transaction_number,
                'date' => $payment->payment_date?->format('Y-m-d') ?? '',
                'sort_date' => ($payment->payment_date?->format('Y-m-d') ?? '').' '.$payment->created_at?->format('H:i:s'),
                'party' => $payment->party?->party_name ?? '—',
                'type' => 'received',
                'method' => $payment->method,
                'account' => $payment->account?->account_name ?? '—',
                'account_id' => $payment->account_id,
                'amount' => (float) $payment->amount,
                'reference' => $payment->reference,
                'status' => $payment->status ?? 'completed',
                'direction' => 'in',
            ]);

        $paid = PurchasePayment::query()->with(['party', 'account'])->get()
            ->map(fn (PurchasePayment $payment) => [
                'number' => $payment->transaction_number,
                'date' => $payment->payment_date?->format('Y-m-d') ?? '',
                'sort_date' => ($payment->payment_date?->format('Y-m-d') ?? '').' '.$payment->created_at?->format('H:i:s'),
                'party' => $payment->party?->party_name ?? '—',
                'type' => 'paid',
                'method' => $payment->method,
                'account' => $payment->account?->account_name ?? '—',
                'account_id' => $payment->account_id,
                'amount' => (float) $payment->amount,
                'reference' => $payment->reference,
                'status' => $payment->status ?? 'completed',
                'direction' => 'out',
            ]);

        return $received->concat($paid);
    }

    private function activeAccounts()
    {
        return CashAccount::query()->where('status', CashAccount::STATUS_ACTIVE)
            ->orderBy('account_name')->get(['id', 'account_name', 'account_type']);
    }

    private function methods(): array
    {
        return [
            'cash' => 'Cash',
            'bank_transfer' => 'Bank Transfer',
            'cheque' => 'Cheque',
            'online' => 'Online',
        ];
    }
}
