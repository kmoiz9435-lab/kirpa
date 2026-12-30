<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePurchaseRequest;
use App\Http\Requests\UpdatePurchaseRequest;
use App\Models\Broker;
use App\Models\CashAccount;
use App\Models\Party;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseOrder;
use App\Models\PurchasePayment;
use App\Models\Warehouse;
use App\Services\BrokerCommissionService;
use App\Services\PaymentReminderService;
use App\Services\PurchaseCalculator;
use App\Services\PurchaseStockService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PurchaseController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly PurchaseCalculator $calculator,
        private readonly PurchaseStockService $stock,
        private readonly BrokerCommissionService $commissions,
    ) {
    }

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Purchase::class);

        $search = trim((string) $request->input('search', ''));
        $from = $request->date('from')?->format('Y-m-d');
        $to = $request->date('to')?->format('Y-m-d');
        $paymentStatus = $request->input('payment_status');
        $status = $request->input('status');

        $purchases = Purchase::query()
            ->with(['party', 'user'])
            ->search($search)
            ->betweenDates($from, $to)
            ->ofPaymentStatus($paymentStatus)
            ->ofStatus($status)
            ->latest('purchase_date')
            ->latest('id')
            ->paginate((int) config('purchases.per_page', 15))
            ->withQueryString();

        return view('purchases.index', [
            'purchases' => $purchases,
            'search' => $search,
            'from' => $from,
            'to' => $to,
            'paymentStatus' => $paymentStatus,
            'status' => $status,
            'hasFilters' => $search !== '' || $from || $to || $paymentStatus || $status,
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Purchase::class);

        $sourceOrder = null;
        $prefilledItems = collect();
        $purchaseDefaults = [
            'purchase_date' => now()->toDateString(),
            'invoice_number' => Purchase::generateInvoiceNumber(),
            'discount_type' => Purchase::DISCOUNT_FIXED,
            'discount_value' => 0,
            'freight_charges' => 0,
            'other_charges' => 0,
            'paid_amount' => 0,
            'status' => Purchase::STATUS_CONFIRMED,
        ];

        if ($request->filled('purchase_order_id')) {
            $sourceOrder = PurchaseOrder::query()
                ->with(['party', 'broker', 'items.product.unit'])
                ->find($request->integer('purchase_order_id'));

            if ($sourceOrder && ! in_array($sourceOrder->status, [PurchaseOrder::STATUS_CANCELLED, PurchaseOrder::STATUS_CONVERTED], true)) {
                $purchaseDefaults['party_id'] = $sourceOrder->party_id;
                $purchaseDefaults['broker_id'] = $sourceOrder->broker_id;
                $purchaseDefaults['purchase_order_id'] = $sourceOrder->id;
                $purchaseDefaults['notes'] = 'PO '.$sourceOrder->order_number.($sourceOrder->notes ? ' — '.$sourceOrder->notes : '');

                $prefilledItems = $sourceOrder->items
                    ->filter(fn ($oi) => $oi->remainingQuantity() > 0)
                    ->map(fn ($oi) => new PurchaseItem([
                        'product_id' => $oi->product_id,
                        'unit_id' => $oi->unit_id,
                        'unit_name' => $oi->unit_name,
                        'quantity' => $oi->remainingQuantity(),
                        'purchase_price' => (float) $oi->unit_price,
                        'discount' => 0,
                    ]))
                    ->values();
            } else {
                $sourceOrder = null;
            }
        }

        return view('purchases.create', [
            'purchase' => new Purchase($purchaseDefaults),
            'parties' => $this->suppliers(),
            'brokers' => $this->brokers($purchaseDefaults['broker_id'] ?? null),
            'products' => $this->products(),
            'warehouses' => Warehouse::query()->active()->orderByDesc('is_default')->orderBy('name')->get(),
            'defaultWarehouseId' => Warehouse::query()->where('is_default', true)->value('id'),
            'items' => $prefilledItems,
            'sourceOrder' => $sourceOrder,
        ]);
    }

    public function store(StorePurchaseRequest $request): RedirectResponse
    {
        $this->authorize('create', Purchase::class);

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
            $validated['purchase_date'],
            $validated['credit_days'] ?? null,
            $validated['due_date'] ?? null
        );

        $purchase = DB::transaction(function () use ($validated, $calculated, $schedule, $userId) {
            $purchase = Purchase::create([
                'invoice_number' => Purchase::generateInvoiceNumber(),
                'party_id' => $validated['party_id'],
                'purchase_order_id' => $validated['purchase_order_id'] ?? null,
                'warehouse_id' => $validated['warehouse_id'] ?? Warehouse::query()->where('is_default', true)->value('id'),
                'purchase_date' => $validated['purchase_date'],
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
                'notes' => $validated['notes'] ?? null,
                'status' => Purchase::STATUS_CONFIRMED,
                'is_pending_soda' => (bool) ($validated['is_pending_soda'] ?? false),
                'user_id' => $userId,
            ]);

            foreach ($calculated['items'] as $idx => $item) {
                $lotNumber = trim((string) ($validated['items'][$idx]['lot_number'] ?? ''));
                if ($lotNumber !== '') {
                    $lot = \App\Models\ProductLot::query()->firstOrCreate(
                        ['product_id' => $item['product_id'], 'lot_number' => $lotNumber],
                        ['purchase_price' => $item['purchase_price'] ?? null]
                    );
                    $item['lot_id'] = $lot->id;
                }
                $purchase->items()->create($item);
            }

            $this->recordPayment($purchase, (float) $calculated['paid_amount'], $validated['purchase_date'], 'cash', 'Payment recorded with purchase invoice');

            // Stock is increased only for this confirmed purchase, with one
            // movement per item through the Step 3 stock system.
            $this->stock->apply($purchase->load('items'), $userId);

            $this->commissions->syncFromPurchase($purchase->fresh('items'), $validated, $userId);

            if (! empty($validated['purchase_order_id'])) {
                $this->syncPurchaseOrderReceiving((int) $validated['purchase_order_id'], $purchase);
            }

            return $purchase;
        });

        return redirect()->route('purchases.show', $purchase)
            ->with('success', 'Purchase '.$purchase->invoice_number.' was recorded successfully.');
    }

    public function show(Purchase $purchase): View
    {
        $this->authorize('view', $purchase);

        return view('purchases.show', [
            'purchase' => $purchase->load(['party', 'broker', 'brokerCommission', 'items.product.unit', 'payments']),
        ]);
    }

    public function edit(Purchase $purchase): View|RedirectResponse
    {
        $this->authorize('update', $purchase);

        if ($purchase->isCancelled()) {
            return redirect()->route('purchases.show', $purchase)
                ->with('error', 'A cancelled purchase cannot be edited.');
        }

        return view('purchases.edit', [
            'purchase' => $purchase->load('items.product.unit'),
            'parties' => $this->suppliers(),
            'brokers' => $this->brokers($purchase->broker_id),
            'products' => $this->products(),
            'warehouses' => Warehouse::query()->active()->orderByDesc('is_default')->orderBy('name')->get(),
            'defaultWarehouseId' => $purchase->warehouse_id ?: Warehouse::query()->where('is_default', true)->value('id'),
            'items' => $purchase->items,
        ]);
    }

    public function update(UpdatePurchaseRequest $request, Purchase $purchase): RedirectResponse
    {
        $this->authorize('update', $purchase);

        if ($purchase->isCancelled()) {
            return redirect()->route('purchases.show', $purchase)
                ->with('error', 'A cancelled purchase cannot be edited.');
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
        $oldPaid = (float) $purchase->paid_amount;
        $schedule = PaymentReminderService::resolveSchedule(
            $validated['purchase_date'],
            $validated['credit_days'] ?? null,
            $validated['due_date'] ?? null
        );

        DB::transaction(function () use ($purchase, $validated, $calculated, $schedule, $userId, $oldPaid) {
            $newItems = collect($calculated['items']);
            $oldItems = $purchase->items;

            // Audit fix: credit the replacement lines before removing the old
            // ones. This is algebraically the same as reverse-then-apply but
            // never drives stock negative when a later sale consumed part of
            // the original purchase. Both real movements are still recorded.
            $this->stock->assertEditWillNotGoNegative($purchase, $newItems);

            $purchase->items()->delete();

            foreach ($calculated['items'] as $idx => $item) {
                $lotNumber = trim((string) ($validated['items'][$idx]['lot_number'] ?? ''));
                if ($lotNumber !== '') {
                    $lot = \App\Models\ProductLot::query()->firstOrCreate(
                        ['product_id' => $item['product_id'], 'lot_number' => $lotNumber],
                        ['purchase_price' => $item['purchase_price'] ?? null]
                    );
                    $item['lot_id'] = $lot->id;
                }
                $purchase->items()->create($item);
            }

            $this->stock->apply($purchase->load('items'), $userId);
            $this->stock->reverseItems($oldItems, $purchase->invoice_number, $userId);

            $purchase->update([
                'party_id' => $validated['party_id'],
                'purchase_date' => $validated['purchase_date'],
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
            ]);

            if (abs((float) $calculated['paid_amount'] - $oldPaid) > 0.001) {
                $this->recordPayment(
                    $purchase,
                    (float) $calculated['paid_amount'] - $oldPaid,
                    now()->toDateString(),
                    'adjustment',
                    'Payment adjusted while editing invoice '.$purchase->invoice_number
                );
            }

            $this->commissions->syncFromPurchase($purchase->fresh('items'), $validated, $userId);
        });

        return redirect()->route('purchases.show', $purchase)
            ->with('success', 'Purchase '.$purchase->invoice_number.' was updated and stock was adjusted.');
    }

    public function cancel(Request $request, Purchase $purchase): RedirectResponse
    {
        $this->authorize('cancel', $purchase);

        if ($purchase->isCancelled()) {
            return redirect()->route('purchases.show', $purchase)
                ->with('error', 'This purchase is already cancelled.');
        }

        DB::transaction(function () use ($purchase, $request) {
            $this->stock->reverse($purchase, $request->user()?->id);
            $purchase->update(['status' => Purchase::STATUS_CANCELLED]);
            $this->commissions->syncFromPurchase($purchase->fresh(), ['broker_id' => $purchase->broker_id], $request->user()?->id);
        });

        return redirect()->route('purchases.show', $purchase)
            ->with('success', 'Purchase '.$purchase->invoice_number.' was cancelled and its stock effect was reversed.');
    }

    public function print(Purchase $purchase): View
    {
        $this->authorize('view', $purchase);

        return view('purchases.print', [
            'purchase' => $purchase->load(['party', 'broker', 'items.product.unit']),
        ]);
    }

    private function syncPurchaseOrderReceiving(int $orderId, Purchase $purchase): void
    {
        $order = PurchaseOrder::query()->with('items')->lockForUpdate()->find($orderId);
        if (! $order || $order->status === PurchaseOrder::STATUS_CANCELLED) {
            return;
        }

        foreach ($purchase->items as $pItem) {
            $orderItem = $order->items->firstWhere('product_id', $pItem->product_id);
            if ($orderItem) {
                $newReceived = round((float) $orderItem->received_quantity + (float) $pItem->quantity, 3);
                $orderItem->update(['received_quantity' => $newReceived]);
            }
        }

        $order->refresh();
        $allDone = $order->items->every(fn ($oi) => (float) $oi->received_quantity + 0.0001 >= (float) $oi->quantity);

        $order->update([
            'status' => $allDone ? PurchaseOrder::STATUS_CONVERTED : PurchaseOrder::STATUS_PARTIAL,
            'purchase_id' => $purchase->id,
        ]);
    }

    private function recordPayment(Purchase $purchase, float $amount, string $date, string $method, string $note): void
    {
        if (abs($amount) < 0.001) {
            return;
        }

        PurchasePayment::create([
            'purchase_id' => $purchase->id,
            'party_id' => $purchase->party_id,
            'amount' => round($amount, 2),
            'payment_date' => $date,
            'method' => $method,
            // Invoice-level payments without an explicit account are cash.
            'account_id' => CashAccount::query()->where('account_name', 'Cash')->value('id'),
            'notes' => $note,
        ]);
    }

    private function suppliers()
    {
        return Party::query()
            ->whereIn('party_type', [Party::TYPE_SUPPLIER, Party::TYPE_BOTH])
            ->where('status', Party::STATUS_ACTIVE)
            ->orderBy('party_name')
            ->get(['id', 'party_name', 'party_code', 'mobile']);
    }

    private function brokers(?int $selectedId = null)
    {
        return Broker::query()
            ->forDeals(Broker::APPLICABLE_PURCHASES)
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
                'warehouseStocks',
                'productUnits' => fn ($q) => $q->where('status', 'active')->with('unit'),
            ])
            ->orderBy('product_name')
            ->get(['id', 'product_name', 'sku', 'barcode', 'purchase_price', 'unit_id']);
    }
}
