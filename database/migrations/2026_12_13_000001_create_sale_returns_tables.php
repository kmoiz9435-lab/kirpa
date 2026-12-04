<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sales returns are new source documents. They never overwrite the original
 * sale or its lines: returned quantities are tracked per sale line and the
 * invoice keeps its own return status / returned amount.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_returns', function (Blueprint $table) {
            $table->id();
            $table->string('return_number', 40)->unique();
            $table->foreignId('sale_id')->constrained()->restrictOnDelete();
            $table->foreignId('party_id')->constrained()->restrictOnDelete();
            $table->date('return_date');
            $table->string('reason', 120);
            $table->string('settlement', 24)->default('invoice_adjustment');
            $table->foreignId('account_id')->nullable()->constrained('cash_accounts')->nullOnDelete();
            $table->decimal('return_amount', 14, 2)->default(0);
            $table->decimal('inventory_cost', 14, 2)->default(0);
            $table->decimal('adjustment_amount', 14, 2)->default(0);
            $table->text('notes')->nullable();
            $table->string('status', 12)->default('approved');
            $table->boolean('effects_reversed')->default(false);
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('inventory_journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index('sale_id', 'sale_returns_sale_id_index');
            $table->index('party_id', 'sale_returns_party_id_index');
            $table->index('return_date', 'sale_returns_date_index');
            $table->index('status', 'sale_returns_status_index');
        });

        Schema::create('sale_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sale_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_price', 12, 2);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('amount', 14, 2);
            $table->decimal('unit_cost', 12, 2)->default(0);
            $table->string('condition', 10)->default('good');
            $table->string('note', 200)->nullable();
            $table->timestamps();

            $table->unique(['sale_return_id', 'sale_item_id'], 'sale_return_items_unique_line');
            $table->index('product_id', 'sale_return_items_product_id_index');
        });

        $this->createAuditTable();
    }

    public function down(): void
    {
        Schema::dropIfExists('return_audit_logs');
        Schema::dropIfExists('sale_return_items');
        Schema::dropIfExists('sale_returns');
    }

    private function createAuditTable(): void
    {
        if (Schema::hasTable('return_audit_logs')) {
            return;
        }

        Schema::create('return_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('return_type', 10);
            $table->unsignedBigInteger('return_id');
            $table->string('action', 30);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->json('changes')->nullable();
            $table->timestamps();

            $table->index(['return_type', 'return_id'], 'return_audit_logs_subject_index');
        });
    }
};
