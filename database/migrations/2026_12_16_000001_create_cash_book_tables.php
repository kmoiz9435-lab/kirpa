<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_book_entries', function (Blueprint $table) {
            $table->id();
            $table->string('voucher_number', 40)->unique();
            $table->date('entry_date');
            $table->string('entry_type', 16); // in | out | transfer
            $table->foreignId('account_id')->constrained('cash_accounts')->restrictOnDelete();
            $table->foreignId('to_account_id')->nullable()->constrained('cash_accounts')->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->string('method', 30)->default('cash');
            $table->string('category', 80)->nullable();
            $table->string('title', 200);
            $table->string('reference', 80)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('chart_account_id')->nullable()->constrained('chart_of_accounts')->nullOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->string('status', 12)->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index('entry_date', 'cash_book_entries_date_index');
            $table->index('entry_type', 'cash_book_entries_type_index');
            $table->index('status', 'cash_book_entries_status_index');
        });

        Schema::create('cash_book_closings', function (Blueprint $table) {
            $table->id();
            $table->string('closing_number', 40)->unique();
            $table->date('closing_date')->unique();

            $table->decimal('opening_cash', 14, 2)->default(0);
            $table->decimal('cash_in', 14, 2)->default(0);
            $table->decimal('cash_out', 14, 2)->default(0);
            $table->decimal('expected_cash', 14, 2)->default(0);
            $table->decimal('actual_cash', 14, 2)->default(0);
            $table->decimal('cash_difference', 14, 2)->default(0);

            $table->decimal('opening_bank', 14, 2)->default(0);
            $table->decimal('bank_in', 14, 2)->default(0);
            $table->decimal('bank_out', 14, 2)->default(0);
            $table->decimal('expected_bank', 14, 2)->default(0);
            $table->decimal('actual_bank', 14, 2)->default(0);
            $table->decimal('bank_difference', 14, 2)->default(0);

            $table->decimal('opening_total', 14, 2)->default(0);
            $table->decimal('total_in', 14, 2)->default(0);
            $table->decimal('total_out', 14, 2)->default(0);
            $table->decimal('expected_total', 14, 2)->default(0);
            $table->decimal('actual_total', 14, 2)->default(0);
            $table->decimal('total_difference', 14, 2)->default(0);

            $table->unsignedInteger('transaction_count')->default(0);
            $table->json('account_snapshots')->nullable();
            $table->json('module_summary')->nullable();
            $table->json('denominations')->nullable();
            $table->text('notes')->nullable();

            $table->string('status', 12)->default('closed');
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('reopened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reopened_at')->nullable();
            $table->string('reopen_reason', 255)->nullable();
            $table->timestamps();

            $table->index('status', 'cash_book_closings_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_book_closings');
        Schema::dropIfExists('cash_book_entries');
    }
};
