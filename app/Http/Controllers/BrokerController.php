<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBrokerRequest;
use App\Http\Requests\UpdateBrokerRequest;
use App\Models\Broker;
use App\Models\BrokerCommission;
use App\Models\BrokerPayment;
use App\Services\BrokerLedgerService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BrokerController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly BrokerLedgerService $ledger)
    {
    }

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Broker::class);

        $search = trim((string) $request->input('search', ''));
        $applicableOn = in_array($request->input('applicable_on'), [
            Broker::APPLICABLE_SALES, Broker::APPLICABLE_PURCHASES, Broker::APPLICABLE_BOTH,
        ], true) ? $request->input('applicable_on') : null;
        $status = in_array($request->input('status'), [Broker::STATUS_ACTIVE, Broker::STATUS_INACTIVE], true)
            ? $request->input('status')
            : null;

        $brokers = Broker::query()
            ->search($search)
            ->ofApplicableOn($applicableOn)
            ->ofStatus($status)
            ->latest()
            ->paginate((int) config('brokers.per_page', 15))
            ->withQueryString();

        $brokerIds = $brokers->pluck('id')->all();
        $commTotals = BrokerCommission::query()
            ->confirmed()
            ->whereIn('broker_id', $brokerIds)
            ->selectRaw('broker_id, COALESCE(SUM(commission_amount), 0) AS total_commission')
            ->groupBy('broker_id')
            ->pluck('total_commission', 'broker_id');

        $paidTotals = BrokerPayment::query()
            ->completed()
            ->whereIn('broker_id', $brokerIds)
            ->selectRaw('broker_id, COALESCE(SUM(amount), 0) AS total_paid')
            ->groupBy('broker_id')
            ->pluck('total_paid', 'broker_id');

        $adjTotals = DB::table('broker_ledger_adjustments')
            ->whereIn('broker_id', $brokerIds)
            ->selectRaw("broker_id, COALESCE(SUM(CASE WHEN direction = 'increase' THEN amount ELSE -amount END), 0) AS delta")
            ->groupBy('broker_id')
            ->pluck('delta', 'broker_id');

        $payables = [];
        foreach ($brokers as $b) {
            $payables[$b->id] = round(
                (float) $b->opening_payable + (float) ($commTotals[$b->id] ?? 0) + (float) ($adjTotals[$b->id] ?? 0) - (float) ($paidTotals[$b->id] ?? 0),
                2
            );
        }

        $stats = [
            'total_brokers' => Broker::query()->count(),
            'active_brokers' => Broker::query()->where('status', Broker::STATUS_ACTIVE)->count(),
            'total_commission' => round((float) BrokerCommission::query()->confirmed()->sum('commission_amount'), 2),
            'total_paid' => round((float) BrokerPayment::query()->completed()->sum('amount'), 2),
            'outstanding_payable' => $this->ledger->totalOutstandingPayable(),
        ];

        return view('brokers.index', [
            'brokers' => $brokers,
            'payables' => $payables,
            'stats' => $stats,
            'search' => $search,
            'applicableOn' => $applicableOn,
            'status' => $status,
            'hasFilters' => $search !== '' || $applicableOn !== null || $status !== null,
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Broker::class);

        return view('brokers.create', [
            'broker' => new Broker([
                'applicable_on' => Broker::APPLICABLE_BOTH,
                'commission_type' => Broker::COMMISSION_PERCENT,
                'default_commission_rate' => 0,
                'opening_payable' => 0,
                'status' => Broker::STATUS_ACTIVE,
            ]),
        ]);
    }

    public function store(StoreBrokerRequest $request): RedirectResponse
    {
        $this->authorize('create', Broker::class);

        $validated = $request->validated();

        $broker = DB::transaction(function () use ($validated) {
            $validated['broker_code'] = Broker::generateCode();
            $validated['opening_payable'] ??= 0;

            return Broker::create($validated);
        });

        return redirect()->route('brokers.index')
            ->with('success', 'Broker "'.$broker->broker_name.'" was created with code '.$broker->broker_code.'.');
    }

    public function show(Broker $broker): View
    {
        $this->authorize('view', $broker);

        $commissions = BrokerCommission::query()
            ->with(['sale', 'purchase', 'party'])
            ->where('broker_id', $broker->id)
            ->latest('commission_date')
            ->latest('id')
            ->limit(15)
            ->get();

        $payments = BrokerPayment::query()
            ->with('account')
            ->where('broker_id', $broker->id)
            ->latest('payment_date')
            ->latest('id')
            ->limit(15)
            ->get();

        return view('brokers.show', [
            'broker' => $broker,
            'summary' => $this->ledger->summary($broker),
            'commissions' => $commissions,
            'payments' => $payments,
        ]);
    }

    public function edit(Broker $broker): View
    {
        $this->authorize('update', $broker);

        return view('brokers.edit', ['broker' => $broker]);
    }

    public function update(UpdateBrokerRequest $request, Broker $broker): RedirectResponse
    {
        $this->authorize('update', $broker);

        $validated = $request->validated();
        unset($validated['broker_code']);
        $validated['opening_payable'] ??= 0;

        DB::transaction(fn () => $broker->update($validated));

        return redirect()->route('brokers.index')
            ->with('success', 'Broker "'.$broker->broker_name.'" was updated successfully.');
    }

    public function destroy(Broker $broker): RedirectResponse
    {
        $this->authorize('delete', $broker);

        if ($broker->hasTransactions()) {
            return redirect()->route('brokers.index')->with(
                'error',
                'This broker cannot be deleted because transactions or commissions are linked to it. Set its status to inactive instead.'
            );
        }

        DB::transaction(fn () => $broker->delete());

        return redirect()->route('brokers.index')
            ->with('success', 'Broker was deleted successfully.');
    }
}
