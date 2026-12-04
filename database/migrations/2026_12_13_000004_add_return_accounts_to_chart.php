<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adds only the accounts the return journals need. No existing account is
 * renamed or removed. Contra accounts are typed explicitly so the existing P&L
 * (which sums only `expense` type journal lines) cannot double-count them.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('chart_of_accounts')) {
            return;
        }

        $now = now()->format('Y-m-d H:i:s');

        DB::table('chart_of_accounts')->insertOrIgnore([
            ['code' => '1400', 'name' => 'Inventory', 'account_type' => 'asset', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now],
            ['code' => '2100', 'name' => 'Sales Returns', 'account_type' => 'contra_income', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now],
            ['code' => '3100', 'name' => 'Purchase Returns', 'account_type' => 'contra_expense', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now],
            ['code' => '3200', 'name' => 'Cost of Goods Sold', 'account_type' => 'expense', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('chart_of_accounts')) {
            return;
        }

        DB::table('chart_of_accounts')->whereIn('code', ['1400', '2100', '3100', '3200'])->delete();
    }
};
