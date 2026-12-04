<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Expense Management. NOT duplicate accounting: expenses are their own records
 * and are posted into the EXISTING accounting (JournalService / chart_of_accounts)
 * and reduce cash/bank via CashAccountService. Cancelled expenses excluded.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('slug', 100)->unique();
            $table->text('description')->nullable();
            $table->string('status', 10)->default('active');
            $table->timestamps();
            $table->index('status', 'expense_categories_status_index');
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('expense_number', 40)->unique();
            $table->date('expense_date');
            $table->foreignId('expense_category_id')->constrained()->restrictOnDelete();
            $table->string('title', 200);
            $table->decimal('amount', 14, 2);
            $table->string('payment_method', 10)->default('cash'); // cash | bank
            $table->foreignId('account_id')->constrained('cash_accounts')->restrictOnDelete();
            $table->string('reference_number', 100)->nullable();
            $table->text('description')->nullable();
            $table->string('attachment_path', 255)->nullable(); // optional receipt
            $table->string('status', 10)->default('active'); // active | cancelled
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->timestamps();

            $table->index('expense_date', 'expenses_date_index');
            $table->index('expense_category_id', 'expenses_category_index');
            $table->index('status', 'expenses_status_index');
            $table->index('account_id', 'expenses_account_index');
            $table->index('created_by', 'expenses_created_by_index');
        });

        Schema::create('expense_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_id')->constrained()->cascadeOnDelete();
            $table->string('action', 30); // created | updated | cancelled | reactivated
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('changes')->nullable();
            $table->timestamps();
            $table->index(['expense_id', 'action'], 'expense_audit_expense_action_index');
        });

        // default expense categories
        $now = now()->format('Y-m-d H:i:s');
        $defaults = ['Office Rent','Employee Salaries','Electricity','Internet','Telephone','Transportation','Fuel','Maintenance','Marketing','Office Supplies','Other Expenses'];
        foreach ($defaults as $name) {
            DB::table('expense_categories')->insertOrIgnore([
                'name' => $name, 'slug' => \Illuminate\Support\Str::slug($name), 'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        // ensure appropriate expense account exists in existing chart
        DB::table('chart_of_accounts')->insertOrIgnore([
            ['code' => '4100', 'name' => 'Operating Expenses', 'account_type' => 'expense', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_audit_logs');
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('expense_categories');
    }
};
