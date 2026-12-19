<?php

namespace App\Http\Controllers;

use App\Models\Broker;
use App\Models\Party;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseOrder;
use App\Services\PurchaseCalculator;
use App\Services\PurchaseStockService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PurchaseOrderController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly PurchaseCalculator $calculator,
        private readonly PurchaseStockService $stock,
    ) {
    }

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Purchase::class);

        $search = trim((string) $request->input('search', ''));
        $status = in_array($request->input('status'), ['pending', 'confirmed', 'converted', 'cancelled'], true)
            ? $request->input('status')
            : null;

        $orders = PurchaseOrder::query()
            ->with(['party', 'broker', 'purchase'])
            ->withCount('items')
            ->when($search !== '', function ($q) use ($search) {
                $q->where('order_number', 'like', '%'.$search.'%')
                    ->orWhereHas('party', fn ($pq) => $pq->where('party_name', 'like', '%'.$search.'%'));
            })
            ->when($status, fn ($q) => $q->where('status', $status))
            ->latest('order_date')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('purchase-orders.index', [
            'orders' => $orders,
            'search' => $search,
            'status' => $status,
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Purchase::class);

        return view('purchase-orders.create', [
            'parties' => Party::query()->whereIn('party_type', ['supplier', 'both'])->orderBy('party_name')->get(),
            'brokers' => Broker::query()->where('status', 'active')->orderBy('broker_name')->get(),
            'products' => Product::query()->with(['unit', 'productUnits.unit', 'stock'])->orderBy('product_name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Purchase::class);

        $validated = $request->validate([
            'party_id' => ['required', 'integer', 'exists:parties,id'],
            'broker_id' => ['nullable', 'integer', 'exists:brokers,id'],
            'order_date' => ['required', 'date'],
            'expected_date' => ['nullable', 'date'],
            'discount_type' => ['nullable', 'in:fixed,percent'],
            'discount_value' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
        ]);

        $order = DB::transaction(function () use ($validated, $request) {
            $subtotal = 0.0;
            $lines = [];
            foreach ($validated['items'] as $row) {
                $qty = round((float) $row['quantity'], 3);
                $price = round((float) $row['unit_price'], 2);
                $total = round($qty * $price, 2);
                $subtotal += $total;

                $product = Product::query()->with('unit')->findOrFail($row['product_id']);
                $unitId = ! empty($row['unit_id']) ? (int) $row['unit_id'] : $product->unit_id;
                $unitName = $product->unit?->short_name ?? $product->unit?->unit_name;

                $lines[] = [
                    'product_id' => $product->id,
                    'unit_id' => $unitId,
                    'unit_name' => $unitName,
                    'quantity' => $qty,
                    'unit_price' => $price,
                    'total' => $total,
                ];
            }

            $discType = $validated['discount_type'] ?? 'fixed';
            $discVal = round((float) ($validated['discount_value'] ?? 0), 2);
            $discAmount = $discType === 'percent'
                ? round($subtotal * min(100, $discVal) / 100, 2)
                : min($subtotal, $discVal);
            $grandTotal = max(0, round($subtotal - $discAmount, 2));

            $order = PurchaseOrder::create([
                'order_number' => PurchaseOrder::generateOrderNumber(),
                'party_id' => $validated['party_id'],
                'broker_id' => $validated['broker_id'] ?? null,
                'order_date' => $validated['order_date'],
                'expected_date' => $validated['expected_date'] ?? null,
                'subtotal' => round($subtotal, 2),
                'discount_type' => $discType,
                'discount_value' => $discVal,
                'discount_amount' => $discAmount,
                'grand_total' => $grandTotal,
                'status' => PurchaseOrder::STATUS_PENDING,
                'notes' => $validated['notes'] ?? null,
                'user_id' => $request->user()?->id,
            ]);

            $order->items()->createMany($lines);

            return $order;
        });

        return redirect()
            ->route('purchase-orders.show', $order)
            ->with('success', 'Purchase Order '.$order->order_number.' created.');
    }

    public function show(PurchaseOrder $purchaseOrder): View
    {
        $this->authorize('view', Purchase::class);

        $purchaseOrder->load(['party', 'broker', 'items.product.unit', 'purchase', 'user']);

        return view('purchase-orders.show', [
            'order' => $purchaseOrder,
        ]);
    }

    public function cancel(PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $this->authorize('create', Purchase::class);

        if ($purchaseOrder->status === PurchaseOrder::STATUS_CONVERTED) {
            return back()->with('error', 'Converted order cannot be cancelled.');
        }

        $purchaseOrder->update(['status' => PurchaseOrder::STATUS_CANCELLED]);

        return back()->with('success', 'Purchase Order '.$purchaseOrder->order_number.' cancelled.');
    }

    public function convert(PurchaseOrder $purchaseOrder, Request $request): RedirectResponse
    {
        $this->authorize('create', Purchase::class);

        if ($purchaseOrder->status === PurchaseOrder::STATUS_CONVERTED && $purchaseOrder->purchase_id) {
            return redirect()->route('purchases.show', $purchaseOrder->purchase_id);
        }

        if ($purchaseOrder->status === PurchaseOrder::STATUS_CANCELLED) {
            return back()->with('error', 'Cancelled order cannot be converted to Purchase.');
        }

        $purchaseOrder->load('items');

        $rawItems = $purchaseOrder->items->map(fn ($i) => [
            'product_id' => $i->product_id,
            'unit_id' => $i->unit_id,
            'quantity' => (float) $i->quantity,
            'purchase_price' => (float) $i->unit_price,
            'discount' => 0,
        ])->all();

        $calculated = $this->calculator->calculate(
            $rawItems,
            $purchaseOrder->discount_type,
            (float) $purchaseOrder->discount_value,
            0
        );

        $userId = $request->user()?->id;

        $purchase = DB::transaction(function () use ($purchaseOrder, $calculated, $userId) {
            $purchase = Purchase::create([
                'invoice_number' => Purchase::generateInvoiceNumber(),
                'party_id' => $purchaseOrder->party_id,
                'broker_id' => $purchaseOrder->broker_id,
                'purchase_date' => now()->toDateString(),
                'subtotal' => $calculated['subtotal'],
                'discount_type' => $calculated['discount_type'],
                'discount_value' => $calculated['discount_value'],
                'discount_amount' => $calculated['discount_amount'],
                'freight_charges' => 0,
                'other_charges' => 0,
                'grand_total' => $calculated['grand_total'],
                'paid_amount' => 0,
                'due_amount' => $calculated['grand_total'],
                'payment_status' => Purchase::PAYMENT_UNPAID,
                'status' => Purchase::STATUS_CONFIRMED,
                'notes' => 'Converted from PO '.$purchaseOrder->order_number.($purchaseOrder->notes ? ' — '.$purchaseOrder->notes : ''),
                'user_id' => $userId,
            ]);

            $purchase->items()->createMany($calculated['items']);
            $this->stock->apply($purchase->load('items'), $userId);

            $purchaseOrder->update([
                'status' => PurchaseOrder::STATUS_CONVERTED,
                'purchase_id' => $purchase->id,
            ]);

            return $purchase;
        });

        return redirect()
            ->route('purchases.show', $purchase)
            ->with('success', 'Purchase Order '.$purchaseOrder->order_number.' converted to Purchase '.$purchase->invoice_number.'.');
    }
}
