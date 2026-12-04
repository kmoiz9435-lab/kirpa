<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePurchaseReturnRequest;
use App\Http\Requests\UpdatePurchaseReturnRequest;
use App\Models\CashAccount;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Services\PurchaseReturnsService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PurchaseReturnController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly PurchaseReturnsService $returns)
    {
    }

    public function index(Request $request): View
    {
        $this->authorize('viewAny', PurchaseReturn::class);

        $search = trim((string) $request->input('search', ''));
        $from = $request->date('from')?->format('Y-m-d');
        $to = $request->date('to')?->format('Y-m-d');
        $status = $request->input('status');
        $settlement = trim((string) $request->input('settlement', ''));

        $returns = PurchaseReturn::query()
            ->with(['purchase', 'party'])
            ->search($search)
            ->betweenDates($from, $to)
            ->when(in_array($status, ['approved', 'cancelled'], true), fn ($query) => $query->where('status', $status))
            ->when($settlement !== '', fn ($query) => $query->where('settlement', $settlement))
            ->latest('return_date')->latest('id')
            ->paginate((int) config('returns.per_page', 15))
            ->withQueryString();

        return view('purchase-returns.index', [
            'returns' => $returns,
            'search' => $search,
            'from' => $from,
            'to' => $to,
            'status' => $status,
            'settlement' => $settlement,
            'hasFilters' => $search !== '' || $from || $to || $status || $settlement,
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', PurchaseReturn::class);
        $this->authorize('approve', PurchaseReturn::class);

        $purchase = $request->filled('purchase_id')
            ? Purchase::query()->with(['party', 'items.product.unit'])->findOrFail((int) $request->input('purchase_id'))
            : null;

        return view('purchase-returns.create', [
            'return' => new PurchaseReturn([
                'return_date' => now()->toDateString(),
                'return_number' => PurchaseReturn::generateReturnNumber(),
                'settlement' => PurchaseReturn::SETTLEMENT_INVOICE,
                'status' => PurchaseReturn::STATUS_APPROVED,
            ]),
            'purchase' => $purchase,
            'purchases' => $this->purchases(),
            'accounts' => $this->accounts(),
            'lines' => $purchase ? $this->lines($purchase) : collect(),
        ]);
    }

    public function store(StorePurchaseReturnRequest $request): RedirectResponse
    {
        $this->authorize('approve', PurchaseReturn::class);

        $return = $this->returns->create($request->validated(), $request->user());

        return redirect()->route('purchase-returns.show', $return)
            ->with('success', 'Purchase return '.$return->return_number.' was approved and posted.');
    }

    public function show(PurchaseReturn $purchaseReturn): View
    {
        $this->authorize('view', $purchaseReturn);

        return view('purchase-returns.show', [
            'return' => $purchaseReturn->load(['purchase.party', 'party', 'account', 'items.product.unit', 'auditLogs.user']),
        ]);
    }

    public function edit(PurchaseReturn $purchaseReturn): View|RedirectResponse
    {
        $this->authorize('update', $purchaseReturn);
        $this->authorize('approve', PurchaseReturn::class);

        if ($purchaseReturn->isCancelled()) {
            return redirect()->route('purchase-returns.show', $purchaseReturn)
                ->with('error', 'A cancelled purchase return cannot be edited.');
        }

        $purchase = $purchaseReturn->purchase()->with(['party', 'items.product.unit'])->firstOrFail();
        $selected = $purchaseReturn->items->keyBy('purchase_item_id');
        $lines = $this->lines($purchase)->map(function (array $line) use ($selected) {
            $current = $selected->get($line['purchase_item_id']);
            if ($current) {
                $line['quantity'] = (float) $current->quantity;
                $line['available'] = round($line['available'] + (float) $current->quantity, 3);
                $line['condition'] = $current->condition;
                $line['note'] = $current->note;
                $line['selected'] = true;
            }

            return $line;
        });

        return view('purchase-returns.edit', [
            'return' => $purchaseReturn,
            'purchase' => $purchase,
            'purchases' => $this->purchases(),
            'accounts' => $this->accounts(),
            'lines' => $lines,
        ]);
    }

    public function update(UpdatePurchaseReturnRequest $request, PurchaseReturn $purchaseReturn): RedirectResponse
    {
        $this->authorize('update', $purchaseReturn);
        $this->authorize('approve', PurchaseReturn::class);

        $return = $this->returns->update($purchaseReturn, $request->validated(), $request->user());

        return redirect()->route('purchase-returns.show', $return)
            ->with('success', 'Purchase return '.$return->return_number.' was updated and its effects were restated.');
    }

    public function cancel(Request $request, PurchaseReturn $purchaseReturn): RedirectResponse
    {
        $this->authorize('cancel', $purchaseReturn);

        $this->returns->cancel($purchaseReturn, $request->user());

        return redirect()->route('purchase-returns.show', $purchaseReturn)
            ->with('success', 'Purchase return '.$purchaseReturn->return_number.' was cancelled; stock, ledger and journals were reversed.');
    }

    public function print(PurchaseReturn $purchaseReturn): View
    {
        $this->authorize('view', $purchaseReturn);

        return view('purchase-returns.print', [
            'return' => $purchaseReturn->load(['purchase', 'party', 'account', 'items.product.unit']),
        ]);
    }

    public function invoiceData(Purchase $purchase): JsonResponse
    {
        $this->authorize('viewAny', PurchaseReturn::class);

        if ($purchase->isCancelled()) {
            abort(422, 'Cancelled invoices cannot be returned.');
        }

        return response()->json([
            'invoice_number' => $purchase->invoice_number,
            'purchase_date' => $purchase->purchase_date?->format('Y-m-d'),
            'party' => [
                'name' => $purchase->party?->party_name,
                'code' => $purchase->party?->party_code,
                'address' => $purchase->party?->address,
                'mobile' => $purchase->party?->mobile,
            ],
            'grand_total' => (float) $purchase->grand_total,
            'due_amount' => (float) $purchase->due_amount,
            'payment_status' => $purchase->payment_status,
            'lines' => $this->lines($purchase->load('items.product.unit'))->values(),
        ]);
    }

    private function lines(Purchase $purchase)
    {
        return $purchase->items->map(fn ($item) => [
            'purchase_item_id' => (int) $item->id,
            'product_id' => (int) $item->product_id,
            'product_name' => $item->product?->product_name,
            'sku' => $item->product?->sku,
            'unit' => $item->product?->unit?->short_name ?: $item->product?->unit?->unit_name,
            'quantity' => 0,
            'available' => round((float) $item->quantity - (float) $item->returned_quantity, 3),
            'purchased_quantity' => round((float) $item->quantity, 3),
            'unit_price' => (float) $item->purchase_price,
        ]);
    }

    private function purchases()
    {
        return Purchase::query()->where('status', Purchase::STATUS_CONFIRMED)
            ->whereHas('items')
            ->with('party')
            ->latest('purchase_date')->latest('id')
            ->get(['id', 'invoice_number', 'party_id', 'purchase_date', 'grand_total', 'due_amount', 'return_status']);
    }

    private function accounts()
    {
        return CashAccount::query()->where('status', CashAccount::STATUS_ACTIVE)
            ->orderBy('account_type')->orderBy('account_name')->get();
    }
}
