<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Payments recorded directly on sale/purchase invoices before accounts
     * were selectable have no account attribution. Treat them as cash so the
     * cash book reflects real money received/paid at invoice creation.
     */
    public function up(): void
    {
        if (! Schema::hasTable('cash_accounts')) {
            return;
        }

        $cashId = DB::table('cash_accounts')->where('account_name', 'Cash')->value('id')
            ?: DB::table('cash_accounts')->where('account_type', 'cash')->value('id');

        if (! $cashId) {
            return;
        }

        foreach (['sale_payments', 'purchase_payments'] as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->whereNull('account_id')->update(['account_id' => $cashId]);
            }
        }
    }

    public function down(): void
    {
        // Historical backfill is intentionally irreversible.
    }
};
