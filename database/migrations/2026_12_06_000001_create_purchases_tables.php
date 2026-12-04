<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number', 40)->unique();
            $table->foreignId('party_id')->constrained()->restrictOnDelete();
            $table->date('purchase_date');
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->string('discount_type', 10)->default('fixed');
            $table->decimal('discount_value', 14, 2)->default(0);
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->decimal('grand_total', 14, 2)->default(0);
            $table->decimal('paid_amount', 14, 2)->default(0);
            $table->decimal('due_amount', 14, 2)->default(0);
            $table->string('payment_status', 12)->default('unpaid');
            $table->text('notes')->nullable();
            $table->string('status', 12)->default('confirmed');

            $table->timestamps();

            $table->index('party_id', 'purchases_party_id_index');
            $table->index('purchase_date', 'purchases_date_index');
            $table->index('payment_status', 'purchases_payment_status_index');
            $table->index('status', 'purchases_status_index');
            $table->index(['party_id', 'status'], 'purchases_party_status_index');
        });

        Schema::create('purchase_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->decimal('purchase_price', 12, 2);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('total', 14, 2);
            $table->timestamps();

            $table->index('purchase_id', 'purchase_items_purchase_id_index');
            $table->index('product_id', 'purchase_items_product_id_index');
            $table->unique(['purchase_id', 'product_id'], 'purchase_items_purchase_product_unique');
        });

        Schema::create('purchase_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->constrained()->cascadeOnDelete();
            $table->foreignId('party_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->date('payment_date');
            $table->string('method', 16)->default('cash');
            $table->string('reference', 80)->nullable();
            $table->text('notes')->nullable();

            $table->timestamps();

            $table->index('purchase_id', 'purchase_payments_purchase_id_index');
            $table->index('party_id', 'purchase_payments_party_id_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchase_payments');
        Schema::dropIfExists('purchase_items');
        Schema::dropIfExists('purchases');
    }
};
