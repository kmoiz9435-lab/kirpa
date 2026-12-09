<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBrokerCommissionRequest;
use App\Models\Broker;
use App\Models\BrokerCommission;
use App\Models\Party;
use App\Services\BrokerCommissionService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BrokerCommissionController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly BrokerCommissionService $commissions)
    {
    }

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Broker::class);

        $search = trim((string) $request->input('search', ''));
        $brokerId = $request->integer('broker_id') ?: null;
        $sourceType = in_array($request->input('source_type'), [
            BrokerCommission::SOURCE_SALE, BrokerCommission::SOURCE_PURCHASE, BrokerCommission::SOURCE_MANUAL,
        ], true) ? $request->input('source_type') : null;
        $paymentStatus = in_array($request->input('payment_status'), [
            BrokerCommission::PAYMENT_PAID, BrokerCommission::PAYMENT_PARTIAL, BrokerCommission::PAYMENT_UNPAID,
        ], true) ? $request->input('payment_status') : null;
        $status = in_array($request->input('status'), [
            BrokerCommission::STATUS_CONFIRMED, BrokerCommission::STATUS_CANCELLED,
        ], true) ? $request->input('status') : null;
        $from = $request->date('from')?->format('Y-m-d');
        $to = $request->date('to')?->format('Y-m-d');

        $query = BrokerCommission::query()
            ->with(['broker', 'sale', 'purchase', 'party'])
            ->search($search)
            ->betweenDates($from, $to)
            ->when($brokerId, fn ($q) => $q->where('broker_id', $brokerId))
            ->when($sourceType, fn ($q) => $q->where('source_type', $sourceType))
            ->when($paymentStatus, fn ($q) => $q->where('payment_status', $paymentStatus))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->latest('commission_date')
            ->latest('id');

        $confirmedTotals = (clone $query)->reorder()->where('status', BrokerCommission::STATUS_CONFIRMED)
            ->selectRaw('COALESCE(SUM(commission_amount), 0) AS total, COALESCE(SUM(paid_amount), 0) AS paid, COALESCE(SUM(due_amount), 0) AS due')
            ->first();

        $commissions = $query->paginate((int) config('brokers.per_page', 15))->withQueryString();

        return view('brokers.commissions.index', [
            'commissions' => $commissions,
            'brokers' => Broker::query()->orderBy('broker_name')->get(['id', 'broker_name', 'broker_code']),
            'totals' => [
                'total' => round((float) ($confirmedTotals->total ?? 0), 2),
                'paid' => round((float) ($confirmedTotals->paid ?? 0), 2),
                'due' => round((float) ($confirmedTotals->due ?? 0), 2),
            ],
            'search' => $search,
            'brokerId' => $brokerId,
            'sourceType' => $sourceType,
            'paymentStatus' => $paymentStatus,
            'status' => $status,
            'from' => $from,
            'to' => $to,
            'hasFilters' => $search !== '' || $brokerId || $sourceType || $paymentStatus || $status || $from || $to,
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('manageCommissions', Broker::class);

        return view('brokers.commissions.create', [
            'brokers' => Broker::query()->where('status', Broker::STATUS_ACTIVE)->orderBy('broker_name')->get(),
            'parties' => Party::query()->where('status', Party::STATUS_ACTIVE)->orderBy('party_name')->get(['id', 'party_name', 'party_code']),
            'selectedBrokerId' => $request->integer('broker_id') ?: null,
            'suggestedNumber' => BrokerCommission::generateNumber(),
        ]);
    }

    public function store(StoreBrokerCommissionRequest $request): RedirectResponse
    {
        $this->authorize('manageCommissions', Broker::class);

        $commission = $this->commissions->createManual($request->validated(), $request->user()?->id);

        return redirect()->route('brokers.commissions.show', $commission)
            ->with('success', 'Broker commission '.$commission->commission_number.' was recorded.');
    }

    public function show(BrokerCommission $commission): View
    {
        $this->authorize('viewAny', Broker::class);

        return view('brokers.commissions.show', [
            'commission' => $commission->load(['broker', 'sale', 'purchase', 'party', 'journalEntry.lines.account', 'allocations.payment', 'creator']),
        ]);
    }

    public function cancel(Request $request, BrokerCommission $commission): RedirectResponse
    {
        $this->authorize('manageCommissions', Broker::class);

        $this->commissions->cancel($commission, $request->user()?->id);

        return redirect()->route('brokers.commissions.show', $commission)
            ->with('success', 'Commission '.$commission->commission_number.' was cancelled and its journal entry was reversed.');
    }
}
