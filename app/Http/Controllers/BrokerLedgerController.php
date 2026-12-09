<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBrokerAdjustmentRequest;
use App\Models\Broker;
use App\Services\BrokerLedgerService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BrokerLedgerController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly BrokerLedgerService $ledger)
    {
    }

    public function show(Request $request, Broker $broker): View
    {
        $this->authorize('ledgerView', $broker);

        $from = $request->date('from')?->format('Y-m-d');
        $to = $request->date('to')?->format('Y-m-d');
        $type = trim((string) $request->input('type', '')) ?: null;
        $search = trim((string) $request->input('search', '')) ?: null;

        return view('brokers.ledger.show', [
            'broker' => $broker,
            'summary' => $this->ledger->summary($broker),
            'rows' => $this->ledger->transactions($broker, $from, $to, $type, $search),
            'types' => $this->ledger->labels(),
            'from' => $from,
            'to' => $to,
            'type' => $type,
            'search' => $search,
            'hasFilters' => $from || $to || $type || $search,
        ]);
    }

    public function statement(Request $request, Broker $broker): View
    {
        $this->authorize('ledgerView', $broker);

        $from = $request->date('from')?->format('Y-m-d') ?? now()->startOfMonth()->toDateString();
        $to = $request->date('to')?->format('Y-m-d') ?? now()->toDateString();

        return view('brokers.ledger.statement', [
            'broker' => $broker,
            'statement' => $this->ledger->statement($broker, $from, $to),
            'from' => $from,
            'to' => $to,
        ]);
    }

    public function export(Request $request, Broker $broker): StreamedResponse
    {
        $this->authorize('ledgerView', $broker);

        $from = $request->date('from')?->format('Y-m-d');
        $to = $request->date('to')?->format('Y-m-d');
        $type = trim((string) $request->input('type', '')) ?: null;
        $search = trim((string) $request->input('search', '')) ?: null;

        $rows = $this->ledger->transactions($broker, $from, $to, $type, $search);
        $filename = $broker->broker_code.'-ledger-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Date', 'Transaction ID', 'Type', 'Description', 'Debit', 'Credit', 'Running Balance', 'Reference']);

            foreach ($rows as $row) {
                fputcsv($out, [
                    $row['date'],
                    $row['transaction_id'],
                    $row['type'],
                    $row['description'],
                    number_format($row['debit'], 2, '.', ''),
                    number_format($row['credit'], 2, '.', ''),
                    number_format($row['running_balance'], 2, '.', ''),
                    $row['reference'],
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function adjustmentForm(Broker $broker): View
    {
        $this->authorize('adjustLedger', $broker);

        return view('brokers.ledger.adjust', [
            'broker' => $broker,
            'summary' => $this->ledger->summary($broker),
        ]);
    }

    public function storeAdjustment(StoreBrokerAdjustmentRequest $request, Broker $broker): RedirectResponse
    {
        $this->authorize('adjustLedger', $broker);

        $this->ledger->createAdjustment($broker, $request->validated(), $request->user()?->id);

        return redirect()->route('brokers.ledger.show', $broker)
            ->with('success', 'Broker ledger adjustment was recorded and posted to accounting.');
    }
}
