<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSaleReturnRequest;
use App\Http\Requests\UpdateSaleReturnRequest;
use App\Models\CashAccount;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Services\SalesReturnService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SaleReturnController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly SalesReturnService $returns)
    {
    }

    public function index(Request $request): View
    {
        $this->authorize('viewAny', SaleReturn::class);

        $search = trim((string) $request->input('search', ''));
        $from = $request->date('from')?->format('Y-m-d');
        $to = $request->date('to')?->format('Y-m-d');
        $status = $request->input('status');
        $settlement = trim((string) $request->input('settlement', ''));

        $returns = SaleReturn::query()
            ->with(['sale', 'party'])
            ->search($search)
            ->betweenDates($from, $to)
            ->when(in_array($status, ['approved', 'cancelled'], true), fn ($query) => $query->where('status', $status))
            ->when($settlement !== '', fn ($query) => $query->where('settlement', $settlement))
            ->latest('return_date')->latest('id')
            ->paginate((int) config('returns.per_page', 15))
            ->withQueryString();

        return view('sales-returns.index', [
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
        $this->authorize('create', SaleReturn::class);
        $this->authorize('approve', SaleReturn::class);

        $sale = $request->filled('sale_id')
            ? Sale::query()->with(['party', 'items.product.unit'])->findOrFail((int) $request->input('sale_id'))
            : null;

        return view('sales-returns.create', [
            'return' => new SaleReturn([
                'return_date' => now()->toDateString(),
                'return_number' => SaleReturn::generateReturnNumber(),
                'settlement' => SaleReturn::SETTLEMENT_INVOICE,
                'status' => SaleReturn::STATUS_APPROVED,
            ]),
            'sale' => $sale,
            'sales' => $this->sales(),
            'accounts' => $this->accounts(),
            'lines' => $sale ? $this->lines($sale) : collect(),
        ]);
    }

    public function store(StoreSaleReturnRequest $request): RedirectResponse
    {
        $this->authorize('approve', SaleReturn::class);

        $return = $this->returns->create($request->validated(), $request->user());

        return redirect()->route('sales-returns.show', $return)
            ->with('success', 'Sales return '.$return->return_number.' was approved and posted.');
    }

    public function show(SaleReturn $saleReturn): View
    {
        $this->authorize('view', $saleReturn);

        return view('sales-returns.show', [
            'return' => $saleReturn->load(['sale.party', 'party', 'account', 'items.product.unit', 'auditLogs.user']),
        ]);
    }

    public function edit(SaleReturn $saleReturn): View|RedirectResponse
    {
        $this->authorize('update', $saleReturn);
        $this->authorize('approve', SaleReturn::class);

        if ($saleReturn->isCancelled()) {
            return redirect()->route('sales-returns.show', $saleReturn)
                ->with('error', 'A cancelled sales return cannot be edited.');
        }

        $sale = $saleReturn->sale()->with(['party', 'items.product.unit'])->firstOrFail();
        $selected = $saleReturn->items->keyBy('sale_item_id');
        $lines = $this->lines($sale)->map(function (array $line) use ($selected) {
            $current = $selected->get($line['sale_item_id']);
            if ($current) {
                $line['quantity'] = (float) $current->quantity;
                $line['available'] = round($line['available'] + (float) $current->quantity, 3);
                $line['condition'] = $current->condition;
                $line['note'] = $current->note;
                $line['selected'] = true;
            }

            return $line;
        });

        return view('sales-returns.edit', [
            'return' => $saleReturn,
            'sale' => $sale,
            'sales' => $this->sales(),
            'accounts' => $this->accounts(),
            'lines' => $lines,
        ]);
    }

    public function update(UpdateSaleReturnRequest $request, SaleReturn $saleReturn): RedirectResponse
    {
        $this->authorize('update', $saleReturn);
        $this->authorize('approve', SaleReturn::class);

        $return = $this->returns->update($saleReturn, $request->validated(), $request->user());

        return redirect()->route('sales-returns.show', $return)
            ->with('success', 'Sales return '.$return->return_number.' was updated and its effects were restated.');
    }

    public function cancel(Request $request, SaleReturn $saleReturn): RedirectResponse
    {
        $this->authorize('cancel', $saleReturn);

        $this->returns->cancel($saleReturn, $request->user());

        return redirect()->route('sales-returns.show', $saleReturn)
            ->with('success', 'Sales return '.$saleReturn->return_number.' was cancelled; stock, ledger and journals were reversed.');
    }

    public function print(SaleReturn $saleReturn): View
    {
        $this->authorize('view', $saleReturn);

        return view('sales-returns.print', [
            'return' => $saleReturn->load(['sale', 'party', 'account', 'items.product.unit']),
        ]);
    }

    /** AJAX source for the vanilla-JS invoice picker. */
    public function invoiceData(Sale $sale): JsonResponse
    {
        $this->authorize('viewAny', SaleReturn::class);

        if ($sale->isCancelled()) {
            abort(422, 'Cancelled invoices cannot be returned.');
        }

        return response()->json([
            'invoice_number' => $sale->invoice_number,
            'sale_date' => $sale->sale_date?->format('Y-m-d'),
            'party' => [
                'name' => $sale->party?->party_name,
                'code' => $sale->party?->party_code,
                'address' => $sale->party?->address,
                'mobile' => $sale->party?->mobile,
            ],
            'grand_total' => (float) $sale->grand_total,
            'due_amount' => (float) $sale->due_amount,
            'payment_status' => $sale->payment_status,
            'lines' => $this->lines($sale->load('items.product.unit'))->values(),
        ]);
    }

    private function lines(Sale $sale)
    {
        return $sale->items->map(fn ($item) => [
            'sale_item_id' => (int) $item->id,
            'product_id' => (int) $item->product_id,
            'product_name' => $item->product?->product_name,
            'sku' => $item->product?->sku,
            'unit' => $item->product?->unit?->short_name ?: $item->product?->unit?->unit_name,
            'quantity' => 0,
            'available' => round((float) $item->quantity - (float) $item->returned_quantity, 3),
            'sold_quantity' => round((float) $item->quantity, 3),
            'unit_price' => (float) $item->sale_price,
        ]);
    }

    private function sales()
    {
        return Sale::query()->where('status', Sale::STATUS_CONFIRMED)
            ->whereHas('items')
            ->with('party')
            ->latest('sale_date')->latest('id')
            ->get(['id', 'invoice_number', 'party_id', 'sale_date', 'grand_total', 'due_amount', 'return_status']);
    }

    private function accounts()
    {
        return CashAccount::query()->where('status', CashAccount::STATUS_ACTIVE)
            ->orderBy('account_type')->orderBy('account_name')->get();
    }
}
