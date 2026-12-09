<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBrokerPaymentRequest;
use App\Models\Broker;
use App\Models\BrokerCommission;
use App\Models\BrokerPayment;
use App\Models\CashAccount;
use App\Services\BrokerLedgerService;
use App\Services\BrokerPaymentService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BrokerPaymentController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly BrokerPaymentService $payments,
        private readonly BrokerLedgerService $ledger,
    ) {
    }

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Broker::class);

        $search = trim((string) $request->input('search', ''));
        $brokerId = $request->integer('broker_id') ?: null;
        $accountId = $request->integer('account_id') ?: null;
        $method = trim((string) $request->input('method', ''));
        $status = in_array($request->input('status'), [BrokerPayment::STATUS_COMPLETED, BrokerPayment::STATUS_CANCELLED], true)
            ? $request->input('status')
            : null;
        $from = $request->date('from')?->format('Y-m-d');
        $to = $request->date('to')?->format('Y-m-d');

        $query = BrokerPayment::query()
            ->with(['broker', 'account'])
            ->betweenDates($from, $to)
            ->when($brokerId, fn ($q) => $q->where('broker_id', $brokerId))
            ->when($accountId, fn ($q) => $q->where('account_id', $accountId))
            ->when($method !== '', fn ($q) => $q->where('method', $method))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($q) use ($search) {
                $s = '%'.$search.'%';
                $q->where(function ($w) use ($s) {
                    $w->where('transaction_number', 'like', $s)
                        ->orWhere('reference', 'like', $s)
                        ->orWhereHas('broker', fn ($b) => $b->where('broker_name', 'like', $s)->orWhere('broker_code', 'like', $s));
                });
            })
            ->latest('payment_date')
            ->latest('id');

        $totalCompleted = (clone $query)->reorder()->completed()->sum('amount');
        $payments = $query->paginate((int) config('brokers.per_page', 15))->withQueryString();

        return view('brokers.payments.index', [
            'payments' => $payments,
            'brokers' => Broker::query()->orderBy('broker_name')->get(['id', 'broker_name', 'broker_code']),
            'accounts' => CashAccount::query()->orderBy('account_name')->get(['id', 'account_name']),
            'totalCompleted' => round((float) $totalCompleted, 2),
            'search' => $search,
            'brokerId' => $brokerId,
            'accountId' => $accountId,
            'method' => $method,
            'status' => $status,
            'from' => $from,
            'to' => $to,
            'hasFilters' => $search !== '' || $brokerId || $accountId || $method !== '' || $status || $from || $to,
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('pay', Broker::class);

        $brokers = Broker::query()->where('status', Broker::STATUS_ACTIVE)->orderBy('broker_name')->get();
        $openingDues = [];
        foreach ($brokers as $broker) {
            $openingDues[$broker->id] = $this->ledger->remainingOpeningPayable($broker);
        }

        $commissions = BrokerCommission::query()
            ->with(['broker', 'sale', 'purchase'])
            ->confirmed()
            ->whereColumn('paid_amount', '<', 'commission_amount')
            ->orderBy('commission_date')
            ->orderBy('id')
            ->get();

        return view('brokers.payments.create', [
            'brokers' => $brokers,
            'openingDues' => $openingDues,
            'commissions' => $commissions,
            'selectedBrokerId' => $request->integer('broker_id') ?: null,
            'accounts' => CashAccount::query()->where('status', CashAccount::STATUS_ACTIVE)->orderBy('account_name')->get(),
            'methods' => [
                'cash' => 'Cash',
                'bank_transfer' => 'Bank Transfer',
                'cheque' => 'Cheque',
                'online' => 'Online',
            ],
            'suggestedNumber' => BrokerPayment::generateNumber(),
        ]);
    }

    public function store(StoreBrokerPaymentRequest $request): RedirectResponse
    {
        $this->authorize('pay', Broker::class);

        $payment = $this->payments->pay($request->validated(), $request->user()?->id);

        return redirect()->route('brokers.payments.show', $payment)
            ->with('success', 'Broker payment '.$payment->transaction_number.' was recorded successfully.');
    }

    public function show(BrokerPayment $payment): View
    {
        $this->authorize('viewAny', Broker::class);

        return view('brokers.payments.show', [
            'payment' => $payment->load(['broker', 'account', 'allocations.commission.sale', 'allocations.commission.purchase', 'journalEntry.lines.account', 'creator']),
        ]);
    }

    public function print(BrokerPayment $payment): View
    {
        $this->authorize('viewAny', Broker::class);

        return view('brokers.payments.print', [
            'payment' => $payment->load(['broker', 'account', 'allocations.commission', 'creator']),
        ]);
    }

    public function cancel(Request $request, BrokerPayment $payment): RedirectResponse
    {
        $this->authorize('pay', Broker::class);

        $this->payments->cancel($payment, $request->user()?->id);

        return redirect()->route('brokers.payments.show', $payment)
            ->with('success', 'Broker payment '.$payment->transaction_number.' was cancelled and commission balances were restored.');
    }
}
