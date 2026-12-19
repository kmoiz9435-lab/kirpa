<?php

namespace App\Http\Controllers;

use App\Models\Broker;
use App\Models\Party;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleOrder;
use App\Services\SaleCalculator;
use App\Services\SaleStockService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SaleOrderController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly SaleCalculator $calculator,
        private readonly SaleStockService $stock,
    ) {
    }

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Sale::class);

        $search = trim((string) $request->input('search', ''));
        $status = in_array($request->input('status'), ['pending', 'confirmed', 'converted', 'cancelled'], true)
            ? $request->input('status')
            : null;

        $orders = SaleOrder::query()
            ->with(['party', 'broker', 'sale'])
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

        return view('sale-orders.index', [
            'orders' => $orders,
            'search' => $search,
            'status' => $status,
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Sale::class);

        return view('sale-orders.create', [
            'parties' => Party::query()->whereIn('party_type', ['customer', 'both'])->orderBy('party_name')->get(),
            'brokers' => Broker::query()->where('status', 'active')->orderBy('broker_name')->get(),
            'products' => Product::query()->with(['unit', 'productUnits.unit', 'stock'])->orderBy('product_name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Sale::class);

        $validated = $request->validate([
            'party_id' => ['required', 'integer', 'exists:parties,id'],
            'broker_id' => ['nullable', 'integer', 'exists:brokers,id'],
            'order_date' => ['required', 'date'],
            'delivery_date' => ['nullable', 'date'],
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

            $order = SaleOrder::create([
                'order_number' => SaleOrder::generateOrderNumber(),
                'party_id' => $validated['party_id'],
                'broker_id' => $validated['broker_id'] ?? null,
                'order_date' => $validated['order_date'],
                'delivery_date' => $validated['delivery_date'] ?? null,
                'subtotal' => round($subtotal, 2),
                'discount_type' => $discType,
                'discount_value' => $discVal,
                'discount_amount' => $discAmount,
                'grand_total' => $grandTotal,
                'status' => SaleOrder::STATUS_PENDING,
                'notes' => $validated['notes'] ?? null,
                'user_id' => $request->user()?->id,
            ]);

            $order->items()->createMany($lines);

            return $order;
        });

        return redirect()
            ->route('sale-orders.show', $order)
            ->with('success', 'Sale Order '.$order->order_number.' created.');
    }

    public function show(SaleOrder $saleOrder): View
    {
        $this->authorize('view', Sale::class);

        $saleOrder->load(['party', 'broker', 'items.product.unit', 'sale', 'user']);

        return view('sale-orders.show', [
            'order' => $saleOrder,
        ]);
    }

    public function cancel(SaleOrder $saleOrder): RedirectResponse
    {
        $this->authorize('create', Sale::class);

        if ($saleOrder->status === SaleOrder::STATUS_CONVERTED) {
            return back()->with('error', 'Converted order cannot be cancelled.');
        }

        $saleOrder->update(['status' => SaleOrder::STATUS_CANCELLED]);

        return back()->with('success', 'Sale Order '.$saleOrder->order_number.' cancelled.');
    }

    public function convert(SaleOrder $saleOrder, Request $request): RedirectResponse
    {
        $this->authorize('create', Sale::class);

        if ($saleOrder->status === SaleOrder::STATUS_CONVERTED && $saleOrder->sale_id) {
            return redirect()->route('sales.show', $saleOrder->sale_id);
        }

        if ($saleOrder->status === SaleOrder::STATUS_CANCELLED) {
            return back()->with('error', 'Cancelled order cannot be converted to Sale.');
        }

        $saleOrder->load('items');

        $rawItems = $saleOrder->items->map(fn ($i) => [
            'product_id' => $i->product_id,
            'unit_id' => $i->unit_id,
            'quantity' => (float) $i->quantity,
            'sale_price' => (float) $i->unit_price,
            'discount' => 0,
        ])->all();

        $calculated = $this->calculator->calculate(
            $rawItems,
            $saleOrder->discount_type,
            (float) $saleOrder->discount_value,
            0
        );

        $userId = $request->user()?->id;

        $sale = DB::transaction(function () use ($saleOrder, $calculated, $userId) {
            $this->stock->assertStockAvailable(collect($calculated['items']));

            $sale = Sale::create([
                'invoice_number' => Sale::generateInvoiceNumber(),
                'party_id' => $saleOrder->party_id,
                'broker_id' => $saleOrder->broker_id,
                'sale_date' => now()->toDateString(),
                'subtotal' => $calculated['subtotal'],
                'discount_type' => $calculated['discount_type'],
                'discount_value' => $calculated['discount_value'],
                'discount_amount' => $calculated['discount_amount'],
                'freight_charges' => 0,
                'other_charges' => 0,
                'grand_total' => $calculated['grand_total'],
                'paid_amount' => 0,
                'due_amount' => $calculated['grand_total'],
                'payment_status' => Sale::PAYMENT_UNPAID,
                'status' => Sale::STATUS_CONFIRMED,
                'notes' => 'Converted from SO '.$saleOrder->order_number.($saleOrder->notes ? ' — '.$saleOrder->notes : ''),
                'user_id' => $userId,
            ]);

            $sale->items()->createMany($calculated['items']);
            $this->stock->apply($sale->load('items'), $userId);

            $saleOrder->update([
                'status' => SaleOrder::STATUS_CONVERTED,
                'sale_id' => $sale->id,
            ]);

            return $sale;
        });

        return redirect()
            ->route('sales.show', $sale)
            ->with('success', 'Sale Order '.$saleOrder->order_number.' converted to Sale '.$sale->invoice_number.'.');
    }
}
