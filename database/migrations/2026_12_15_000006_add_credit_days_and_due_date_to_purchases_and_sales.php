<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            if (! Schema::hasColumn('purchases', 'credit_days')) {
                $table->unsignedInteger('credit_days')->nullable()->after('purchase_date');
            }
            if (! Schema::hasColumn('purchases', 'due_date')) {
                $table->date('due_date')->nullable()->after('credit_days');
                $table->index(['due_date', 'payment_status', 'status'], 'purchases_due_reminder_index');
            }
        });

        Schema::table('sales', function (Blueprint $table) {
            if (! Schema::hasColumn('sales', 'credit_days')) {
                $table->unsignedInteger('credit_days')->nullable()->after('sale_date');
            }
            if (! Schema::hasColumn('sales', 'due_date')) {
                $table->date('due_date')->nullable()->after('credit_days');
                $table->index(['due_date', 'payment_status', 'status'], 'sales_due_reminder_index');
            }
        });
    }

    public function down(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            if (Schema::hasColumn('purchases', 'due_date')) {
                $table->dropIndex('purchases_due_reminder_index');
                $table->dropColumn('due_date');
            }
            if (Schema::hasColumn('purchases', 'credit_days')) {
                $table->dropColumn('credit_days');
            }
        });

        Schema::table('sales', function (Blueprint $table) {
            if (Schema::hasColumn('sales', 'due_date')) {
                $table->dropIndex('sales_due_reminder_index');
                $table->dropColumn('due_date');
            }
            if (Schema::hasColumn('sales', 'credit_days')) {
                $table->dropColumn('credit_days');
            }
        });
    }
};
