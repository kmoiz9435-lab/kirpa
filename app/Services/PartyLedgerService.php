<?php

namespace App\Services;

use App\Models\Party;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Party balances are derived only from real invoices.
 *
 * Opening receivable/payable are never modified. Purchase invoices contribute
 * to payable; sales invoices contribute to receivable, each kept in its own
 * column. No other financial figures are invented.
 */
class PartyLedgerService
{
    public function summary(Party $party): array
    {
        $openingReceivable = (float) $party->opening_receivable;
        $openingPayable = (float) $party->opening_payable;

        $purchaseTotals = null;
        $saleTotals = null;

        if (Schema::hasTable('purchases')) {
            $purchaseTotals = DB::table('purchases')
                ->where('party_id', $party->id)
                ->where('status', 'confirmed')
                ->selectRaw('COALESCE(SUM(grand_total), 0) AS total_purchases,
                             COALESCE(SUM(paid_amount), 0) AS total_paid,
                             COALESCE(SUM(due_amount), 0) AS outstanding')
                ->first();
        }

        if (Schema::hasTable('sales')) {
            $saleTotals = DB::table('sales')
                ->where('party_id', $party->id)
                ->where('status', 'confirmed')
                ->selectRaw('COALESCE(SUM(grand_total), 0) AS total_sales,
                             COALESCE(SUM(paid_amount), 0) AS total_received,
                             COALESCE(SUM(due_amount), 0) AS outstanding')
                ->first();
        }

        $advancePaid = 0.0;
        if (Schema::hasTable('purchase_payments')) {
            $advancePaid = (float) DB::table('purchase_payments')
                ->where('party_id', $party->id)
                ->whereNull('purchase_id')
                ->sum('amount');
        }

        $advanceReceived = 0.0;
        if (Schema::hasTable('sale_payments')) {
            $advanceReceived = (float) DB::table('sale_payments')
                ->where('party_id', $party->id)
                ->whereNull('sale_id')
                ->sum('amount');
        }

        $totalPurchases = (float) ($purchaseTotals->total_purchases ?? 0);
        $totalPaid = round((float) ($purchaseTotals->total_paid ?? 0) + $advancePaid, 2);
        $purchaseOutstanding = (float) ($purchaseTotals->outstanding ?? 0);

        $totalSales = (float) ($saleTotals->total_sales ?? 0);
        $totalReceived = round((float) ($saleTotals->total_received ?? 0) + $advanceReceived, 2);
        $saleOutstanding = (float) ($saleTotals->outstanding ?? 0);

        return [
            'opening_receivable' => $openingReceivable,
            'opening_payable' => $openingPayable,
            'total_sales' => $totalSales,
            'total_purchases' => $totalPurchases,
            'total_received' => $totalReceived,
            'total_paid' => $totalPaid,
            // Separate sides: sales only ever affect receivable.
            'current_receivable' => round($openingReceivable + $saleOutstanding - $advanceReceived, 2),
            'current_payable' => round($openingPayable + $purchaseOutstanding - $advancePaid, 2),
            'transactions_integrated' => ($totalPurchases + $totalPaid + $totalSales + $totalReceived) > 0,
        ];
    }
}
