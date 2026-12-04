<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('party_id')->constrained()->restrictOnDelete();
            $table->string('book', 12);
            $table->string('direction', 10);
            $table->decimal('amount', 14, 2);
            $table->date('adjustment_date');
            $table->string('reason', 120);
            $table->string('reference', 80)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            $table->timestamps();

            $table->index('party_id', 'ledger_adjustments_party_id_index');
            $table->index('adjustment_date', 'ledger_adjustments_date_index');
        });

        Schema::create('chart_of_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 100);
            $table->string('account_type', 20);
            $table->string('status', 10)->default('active');

            $table->timestamps();

            $table->index('account_type', 'chart_accounts_type_index');
        });

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->string('entry_number', 40)->unique();
            $table->date('entry_date');
            $table->string('description', 200);
            $table->string('reference', 80)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 12)->default('posted');

            $table->timestamps();
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('chart_account_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->decimal('debit', 14, 2)->default(0);
            $table->decimal('credit', 14, 2)->default(0);
            $table->string('description', 200)->nullable();

            $table->timestamps();

            $table->index('journal_entry_id', 'journal_lines_entry_id_index');
            $table->index('chart_account_id', 'journal_lines_account_id_index');
        });

        $now = now()->format('Y-m-d H:i:s');

        DB::table('chart_of_accounts')->insertOrIgnore([
            ['code' => '1000', 'name' => 'Cash', 'account_type' => 'asset', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now],
            ['code' => '1100', 'name' => 'Bank', 'account_type' => 'asset', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now],
            ['code' => '1200', 'name' => 'Accounts Receivable', 'account_type' => 'asset', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now],
            ['code' => '1300', 'name' => 'Accounts Payable', 'account_type' => 'liability', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now],
            ['code' => '2000', 'name' => 'Sales', 'account_type' => 'income', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now],
            ['code' => '3000', 'name' => 'Purchases', 'account_type' => 'expense', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now],
            ['code' => '4000', 'name' => 'Expenses', 'account_type' => 'expense', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now],
            ['code' => '5000', 'name' => 'Capital', 'account_type' => 'equity', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('chart_of_accounts');
        Schema::dropIfExists('ledger_adjustments');
    }
};
