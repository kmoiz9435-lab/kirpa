<?php

use App\Models\PurchasePayment;
use App\Models\SalePayment;
use App\Services\PaymentService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $payments = app(PaymentService::class);

        PurchasePayment::query()
            ->with(['account', 'purchase'])
            ->whereHas('purchase', fn ($q) => $q->where('status', 'confirmed'))
            ->orderBy('id')
            ->each(function (PurchasePayment $payment) use ($payments) {
                if ($payment->account) {
                    $payments->postPurchasePaymentJournal($payment, $payment->account, $payment->purchase?->invoice_number);
                }
            });

        SalePayment::query()
            ->with(['account', 'sale'])
            ->whereHas('sale', fn ($q) => $q->where('status', 'confirmed'))
            ->orderBy('id')
            ->each(function (SalePayment $payment) use ($payments) {
                if ($payment->account) {
                    $payments->postSalePaymentJournal($payment, $payment->account, $payment->sale?->invoice_number);
                }
            });
    }

    public function down(): void
    {
        // Backfill migration is non-destructive.
    }
};
