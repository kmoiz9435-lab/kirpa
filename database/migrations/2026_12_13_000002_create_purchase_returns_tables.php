<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Purchase returns mirror sales returns but reduce stock and payables/cash. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_returns', function (Blueprint $table) {
            $table->id();
            $table->string('return_number', 40)->unique();
            $table->foreignId('purchase_id')->constrained()->restrictOnDelete();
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
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index('purchase_id', 'purchase_returns_purchase_id_index');
            $table->index('party_id', 'purchase_returns_party_id_index');
            $table->index('return_date', 'purchase_returns_date_index');
            $table->index('status', 'purchase_returns_status_index');
        });

        Schema::create('purchase_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_price', 12, 2);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('amount', 14, 2);
            $table->decimal('unit_cost', 12, 2)->default(0);
            $table->string('condition', 10)->default('good');
            $table->string('note', 200)->nullable();
            $table->timestamps();

            $table->unique(['purchase_return_id', 'purchase_item_id'], 'purchase_return_items_unique_line');
            $table->index('product_id', 'purchase_return_items_product_id_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_return_items');
        Schema::dropIfExists('purchase_returns');
    }
};
