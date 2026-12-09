<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brokers', function (Blueprint $table) {
            $table->id();
            $table->string('broker_code', 32)->unique();
            $table->string('broker_name', 150);
            $table->string('mobile', 20);
            $table->string('whatsapp', 20)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('tax_id', 60)->nullable();
            $table->string('applicable_on', 12)->default('both'); // sales | purchases | both
            $table->string('commission_type', 12)->default('percent'); // percent | fixed | per_unit
            $table->decimal('default_commission_rate', 12, 4)->default(0);
            $table->decimal('opening_payable', 14, 2)->unsigned()->default(0);
            $table->text('notes')->nullable();
            $table->string('status', 10)->default('active');
            $table->timestamps();

            $table->index('broker_name', 'brokers_name_index');
            $table->index('mobile', 'brokers_mobile_index');
            $table->index(['applicable_on', 'status'], 'brokers_applicable_status_index');
            $table->index('status', 'brokers_status_index');
        });

        Schema::create('broker_commissions', function (Blueprint $table) {
            $table->id();
            $table->string('commission_number', 40)->unique();
            $table->foreignId('broker_id')->constrained('brokers')->restrictOnDelete();
            $table->string('source_type', 12)->default('manual'); // sale | purchase | manual
            $table->foreignId('sale_id')->nullable()->constrained('sales')->nullOnDelete();
            $table->foreignId('purchase_id')->nullable()->constrained('purchases')->nullOnDelete();
            $table->foreignId('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->date('commission_date');
            $table->decimal('deal_amount', 14, 2)->default(0);
            $table->decimal('deal_quantity', 14, 3)->default(0);
            $table->string('commission_type', 12)->default('percent');
            $table->decimal('commission_rate', 12, 4)->default(0);
            $table->decimal('commission_amount', 14, 2)->default(0);
            $table->decimal('paid_amount', 14, 2)->default(0);
            $table->decimal('due_amount', 14, 2)->default(0);
            $table->string('payment_status', 12)->default('unpaid'); // unpaid | partial | paid
            $table->string('status', 12)->default('confirmed'); // confirmed | cancelled
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('broker_id', 'broker_commissions_broker_index');
            $table->index('source_type', 'broker_commissions_source_index');
            $table->index('sale_id', 'broker_commissions_sale_index');
            $table->index('purchase_id', 'broker_commissions_purchase_index');
            $table->index('commission_date', 'broker_commissions_date_index');
            $table->index('payment_status', 'broker_commissions_payment_status_index');
            $table->index('status', 'broker_commissions_status_index');
        });

        Schema::create('broker_payments', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_number', 40)->unique();
            $table->foreignId('broker_id')->constrained('brokers')->restrictOnDelete();
            $table->foreignId('account_id')->constrained('cash_accounts')->restrictOnDelete();
            $table->date('payment_date');
            $table->decimal('amount', 14, 2);
            $table->string('method', 16)->default('cash');
            $table->string('reference', 80)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 12)->default('completed'); // completed | cancelled
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('broker_id', 'broker_payments_broker_index');
            $table->index('account_id', 'broker_payments_account_index');
            $table->index('payment_date', 'broker_payments_date_index');
            $table->index('status', 'broker_payments_status_index');
        });

        Schema::create('broker_payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('broker_payment_id')->constrained('broker_payments')->cascadeOnDelete();
            $table->foreignId('broker_commission_id')->nullable()->constrained('broker_commissions')->restrictOnDelete();
            $table->string('allocation_type', 16)->default('commission'); // commission | opening
            $table->decimal('amount', 14, 2);
            $table->timestamps();

            $table->index('broker_payment_id', 'broker_allocations_payment_index');
            $table->index('broker_commission_id', 'broker_allocations_commission_index');
        });

        Schema::create('broker_ledger_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('broker_id')->constrained('brokers')->restrictOnDelete();
            $table->string('direction', 10); // increase | decrease
            $table->decimal('amount', 14, 2);
            $table->date('adjustment_date');
            $table->string('reason', 120);
            $table->string('reference', 80)->nullable();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('broker_id', 'broker_adjustments_broker_index');
            $table->index('adjustment_date', 'broker_adjustments_date_index');
        });

        Schema::create('broker_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('auditable_type', 40); // commission | payment | adjustment
            $table->unsignedBigInteger('auditable_id');
            $table->string('action', 30);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('changes')->nullable();
            $table->timestamps();

            $table->index(['auditable_type', 'auditable_id'], 'broker_audit_target_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('broker_audit_logs');
        Schema::dropIfExists('broker_ledger_adjustments');
        Schema::dropIfExists('broker_payment_allocations');
        Schema::dropIfExists('broker_payments');
        Schema::dropIfExists('broker_commissions');
        Schema::dropIfExists('brokers');
    }
};
