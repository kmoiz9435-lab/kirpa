<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds only the missing pieces: a minimal cash/bank account structure and
     * account/transaction-number/status columns on the payment tables already
     * created by the Purchase and Sales modules. No duplicate payment system.
     */
    public function up(): void
    {
        Schema::create('cash_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('account_name', 100);
            $table->string('account_type', 10);
            $table->decimal('opening_balance', 14, 2)->default(0);
            $table->string('account_number', 50)->nullable();
            $table->string('bank_name', 100)->nullable();
            $table->string('status', 10)->default('active');

            $table->timestamps();

            $table->index('account_type', 'cash_accounts_type_index');
            $table->index('status', 'cash_accounts_status_index');
        });

        foreach (['sale_payments', 'purchase_payments'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->string('transaction_number', 40)->nullable();
                $blueprint->unsignedBigInteger('account_id')->nullable();
                $blueprint->string('status', 12)->default('completed');
                $blueprint->index('account_id', $blueprint->getTable().'_account_id_index');
            });
        }

        $now = now()->format('Y-m-d H:i:s');

        DB::table('cash_accounts')->insertOrIgnore([
            [
                'account_name' => 'Cash', 'account_type' => 'cash', 'opening_balance' => 0,
                'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
            ],
        ]);

        // Give pre-existing payments stable numbers before adding unique keys.
        $this->backfill('sale_payments', 'RCP');
        $this->backfill('purchase_payments', 'PAY');

        foreach (['sale_payments', 'purchase_payments'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) use ($table) {
                $blueprint->unique('transaction_number', $table.'_transaction_number_unique');
            });
        }
    }

    public function down(): void
    {
        foreach (['sale_payments', 'purchase_payments'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) use ($table) {
                $blueprint->dropUnique($table.'_transaction_number_unique');
                $blueprint->dropColumn(['transaction_number', 'account_id', 'status']);
            });
        }

        Schema::dropIfExists('cash_accounts');
    }

    private function backfill(string $table, string $prefix): void
    {
        $number = 1;

        foreach (DB::table($table)->whereNull('transaction_number')->orderBy('id')->get(['id']) as $row) {
            DB::table($table)->where('id', $row->id)->update([
                'transaction_number' => sprintf('%s-%05d', $prefix, $number++),
            ]);
        }
    }
};
