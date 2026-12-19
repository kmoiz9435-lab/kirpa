<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSaleRequest;
use App\Http\Requests\UpdateSaleRequest;
use App\Models\Broker;
use App\Models\CashAccount;
use App\Models\Party;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\Warehouse;
use App\Services\BrokerCommissionService;
use App\Services\PaymentReminderService;
use App\Services\SaleCalculator;
use App\Services\SaleStockService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SaleController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly SaleCalculator $calculator,
        private readonly SaleStockService $stock,
        private readonly BrokerCommissionService $commissions,
    ) {
    }

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Sale::class);

        $search = trim((string) $request->input('search', ''));
        $from = $request->date('from')?->format('Y-m-d');
        $to = $request->date('to')?->format('Y-m-d');
        $paymentStatus = $request->input('payment_status');
        $status = $request->input('status');

        $sales = Sale::query()
            ->with(['party', 'user'])
            ->search($search)
            ->betweenDates($from, $to)
            ->ofPaymentStatus($paymentStatus)
            ->ofStatus($status)
            ->latest('sale_date')
            ->latest('id')
            ->paginate((int) config('sales.per_page', 15))
            ->withQueryString();

        return view('sales.index', [
            'sales' => $sales,
            'search' => $search,
            'from' => $from,
            'to' => $to,
            'paymentStatus' => $paymentStatus,
            'status' => $status,
            'hasFilters' => $search !== '' || $from || $to || $paymentStatus || $status,
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Sale::class);

        return view('sales.create', [
            'sale' => new Sale([
                'sale_date' => now()->toDateString(),
                'invoice_number' => Sale::generateInvoiceNumber(),
                'discount_type' => Sale::DISCOUNT_FIXED,
                'discount_value' => 0,
                'freight_charges' => 0,
                'other_charges' => 0,
                'paid_amount' => 0,
                'status' => Sale::STATUS_CONFIRMED,
            ]),
            'parties' => $this->customers(),
            'brokers' => $this->brokers(),
            'products' => $this->products(),
            'warehouses' => Warehouse::query()->active()->orderByDesc('is_default')->orderBy('name')->get(),
            'defaultWarehouseId' => Warehouse::query()->where('is_default', true)->value('id'),
            'items' => collect(),
        ]);
    }

    public function store(StoreSaleRequest $request): RedirectResponse
    {
        $this->authorize('create', Sale::class);

        $validated = $request->validated();
        $calculated = $this->calculator->calculate(
            $validated['items'],
            $validated['discount_type'],
            $validated['discount_value'] ?? 0,
            $validated['paid_amount'] ?? 0,
            $validated['freight_charges'] ?? 0,
            $validated['other_charges'] ?? 0
        );
        $userId = $request->user()?->id;
        $schedule = PaymentReminderService::resolveSchedule(
            $validated['sale_date'],
            $validated['credit_days'] ?? null,
            $validated['due_date'] ?? null
        );

        $sale = DB::transaction(function () use ($validated, $calculated, $schedule, $userId) {
            $this->stock->assertStockAvailable(collect($calculated['items']));

            $sale = Sale::create([
                'invoice_number' => Sale::generateInvoiceNumber(),
                'party_id' => $validated['party_id'],
                'warehouse_id' => $validated['warehouse_id'] ?? Warehouse::query()->where('is_default', true)->value('id'),
                'sale_date' => $validated['sale_date'],
                'truck_no' => filled($validated['truck_no'] ?? null) ? trim((string) $validated['truck_no']) : null,
                'credit_days' => $schedule['credit_days'],
                'due_date' => $schedule['due_date'],
                'subtotal' => $calculated['subtotal'],
                'discount_type' => $calculated['discount_type'],
                'discount_value' => $calculated['discount_value'],
                'discount_amount' => $calculated['discount_amount'],
                'freight_charges' => $calculated['freight_charges'],
                'other_charges' => $calculated['other_charges'],
                'grand_total' => $calculated['grand_total'],
                'paid_amount' => $calculated['paid_amount'],
                'due_amount' => $calculated['due_amount'],
                'payment_status' => $calculated['payment_status'],
                'status' => Sale::STATUS_CONFIRMED,
                'is_pending_soda' => (bool) ($validated['is_pending_soda'] ?? false),
                'notes' => $validated['notes'] ?? null,
                'user_id' => $userId,
            ]);

            foreach ($calculated['items'] as $item) {
                $sale->items()->create($item);
            }

            $this->recordPayment($sale, (float) $calculated['paid_amount'], $validated['sale_date'], 'cash', 'Payment recorded with sale invoice');

            // Confirmed sale decreases stock using the existing ledger.
            $this->stock->apply($sale->load('items'), $userId);

            $this->commissions->syncFromSale($sale->fresh('items'), $validated, $userId);

            return $sale;
        });

        return redirect()->route('sales.show', $sale)
            ->with('success', 'Sale '.$sale->invoice_number.' was recorded successfully.');
    }

    public function show(Sale $sale): View
    {
        $this->authorize('view', $sale);

        return view('sales.show', [
            'sale' => $sale->load(['party', 'broker', 'brokerCommission', 'items.product.unit', 'payments']),
        ]);
    }

    public function edit(Sale $sale): View|RedirectResponse
    {
        $this->authorize('update', $sale);

        if ($sale->isCancelled()) {
            return redirect()->route('sales.show', $sale)
                ->with('error', 'A cancelled sale cannot be edited.');
        }

        return view('sales.edit', [
            'sale' => $sale->load('items.product.unit'),
            'parties' => $this->customers(),
            'brokers' => $this->brokers($sale->broker_id),
            'products' => $this->products(),
            'warehouses' => Warehouse::query()->active()->orderByDesc('is_default')->orderBy('name')->get(),
            'defaultWarehouseId' => $sale->warehouse_id ?: Warehouse::query()->where('is_default', true)->value('id'),
            'items' => $sale->items,
        ]);
    }

    public function update(UpdateSaleRequest $request, Sale $sale): RedirectResponse
    {
        $this->authorize('update', $sale);

        if ($sale->isCancelled()) {
            return redirect()->route('sales.show', $sale)
                ->with('error', 'A cancelled sale cannot be edited.');
        }

        $validated = $request->validated();
        $calculated = $this->calculator->calculate(
            $validated['items'],
            $validated['discount_type'],
            $validated['discount_value'] ?? 0,
            $validated['paid_amount'] ?? 0,
            $validated['freight_charges'] ?? 0,
            $validated['other_charges'] ?? 0
        );
        $userId = $request->user()?->id;
        $oldPaid = (float) $sale->paid_amount;
        $schedule = PaymentReminderService::resolveSchedule(
            $validated['sale_date'],
            $validated['credit_days'] ?? null,
            $validated['due_date'] ?? null
        );

        DB::transaction(function () use ($sale, $validated, $calculated, $schedule, $userId, $oldPaid) {
            $newItems = collect($calculated['items']);

            // Reverse the old sale first, then validate and apply the new one.
            $this->stock->assertEditWillNotGoNegative($sale, $newItems);
            $this->stock->reverse($sale, $userId);

            $sale->items()->delete();

            foreach ($calculated['items'] as $item) {
                $sale->items()->create($item);
            }

            $sale->update([
                'party_id' => $validated['party_id'],
                'sale_date' => $validated['sale_date'],
                'truck_no' => filled($validated['truck_no'] ?? null) ? trim((string) $validated['truck_no']) : null,
                'credit_days' => $schedule['credit_days'],
                'due_date' => $schedule['due_date'],
                'subtotal' => $calculated['subtotal'],
                'discount_type' => $calculated['discount_type'],
                'discount_value' => $calculated['discount_value'],
                'discount_amount' => $calculated['discount_amount'],
                'freight_charges' => $calculated['freight_charges'],
                'other_charges' => $calculated['other_charges'],
                'grand_total' => $calculated['grand_total'],
                'paid_amount' => $calculated['paid_amount'],
                'due_amount' => $calculated['due_amount'],
                'payment_status' => $calculated['payment_status'],
                'is_pending_soda' => (bool) ($validated['is_pending_soda'] ?? false),
                'notes' => $validated['notes'] ?? null,
                'user_id' => $userId,
            ]);

            if (abs((float) $calculated['paid_amount'] - $oldPaid) > 0.001) {
                $this->recordPayment(
                    $sale,
                    (float) $calculated['paid_amount'] - $oldPaid,
                    now()->toDateString(),
                    'adjustment',
                    'Payment adjusted while editing invoice '.$sale->invoice_number
                );
            }

            $this->stock->apply($sale->load('items'), $userId);
            $this->commissions->syncFromSale($sale->fresh('items'), $validated, $userId);
        });

        return redirect()->route('sales.show', $sale)
            ->with('success', 'Sale '.$sale->invoice_number.' was updated and stock was adjusted.');
    }

    public function cancel(Request $request, Sale $sale): RedirectResponse
    {
        $this->authorize('cancel', $sale);

        if ($sale->isCancelled()) {
            return redirect()->route('sales.show', $sale)
                ->with('error', 'This sale is already cancelled.');
        }

        DB::transaction(function () use ($sale, $request) {
            $this->stock->reverse($sale, $request->user()?->id);
            $sale->update(['status' => Sale::STATUS_CANCELLED]);
            $this->commissions->syncFromSale($sale->fresh(), ['broker_id' => $sale->broker_id], $request->user()?->id);
        });

        return redirect()->route('sales.show', $sale)
            ->with('success', 'Sale '.$sale->invoice_number.' was cancelled and its stock effect was reversed.');
    }

    public function print(Sale $sale): View
    {
        $this->authorize('view', $sale);

        return view('sales.print', [
            'sale' => $sale->load(['party', 'broker', 'items.product.unit']),
        ]);
    }

    private function recordPayment(Sale $sale, float $amount, string $date, string $method, string $note): void
    {
        if (abs($amount) < 0.001) {
            return;
        }

        SalePayment::create([
            'sale_id' => $sale->id,
            'party_id' => $sale->party_id,
            'amount' => round($amount, 2),
            'payment_date' => $date,
            'method' => $method,
            // Invoice-level payments without an explicit account are cash.
            'account_id' => CashAccount::query()->where('account_name', 'Cash')->value('id'),
            'notes' => $note,
        ]);
    }

    private function customers()
    {
        return Party::query()
            ->whereIn('party_type', [Party::TYPE_CUSTOMER, Party::TYPE_BOTH])
            ->where('status', Party::STATUS_ACTIVE)
            ->orderBy('party_name')
            ->get(['id', 'party_name', 'party_code', 'mobile']);
    }

    private function brokers(?int $selectedId = null)
    {
        return Broker::query()
            ->forDeals(Broker::APPLICABLE_SALES)
            ->where(function ($q) use ($selectedId) {
                $q->where('status', Broker::STATUS_ACTIVE);
                if ($selectedId) {
                    $q->orWhere('id', $selectedId);
                }
            })
            ->orderBy('broker_name')
            ->get(['id', 'broker_name', 'broker_code', 'mobile', 'commission_type', 'default_commission_rate', 'status']);
    }

    private function products()
    {
        return Product::query()
            ->where('status', Product::STATUS_ACTIVE)
            ->with([
                'unit',
                'stock',
                'productUnits' => fn ($q) => $q->where('status', 'active')->with('unit'),
            ])
            ->orderBy('product_name')
            ->get(['id', 'product_name', 'sku', 'barcode', 'sale_price', 'unit_id']);
    }
}
