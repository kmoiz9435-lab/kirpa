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
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number', 40)->unique();
            $table->foreignId('party_id')->constrained()->restrictOnDelete();
            $table->date('sale_date');
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->string('discount_type', 10)->default('fixed');
            $table->decimal('discount_value', 14, 2)->default(0);
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->decimal('grand_total', 14, 2)->default(0);
            $table->decimal('paid_amount', 14, 2)->default(0);
            $table->decimal('due_amount', 14, 2)->default(0);
            $table->string('payment_status', 12)->default('unpaid');
            $table->string('status', 12)->default('confirmed');
            $table->text('notes')->nullable();

            $table->timestamps();

            $table->index('party_id', 'sales_party_id_index');
            $table->index('sale_date', 'sales_date_index');
            $table->index('payment_status', 'sales_payment_status_index');
            $table->index('status', 'sales_status_index');
            $table->index(['party_id', 'status'], 'sales_party_status_index');
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->decimal('sale_price', 12, 2);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('total', 14, 2);
            $table->timestamps();

            $table->index('sale_id', 'sale_items_sale_id_index');
            $table->index('product_id', 'sale_items_product_id_index');
            $table->unique(['sale_id', 'product_id'], 'sale_items_sale_product_unique');
        });

        // Sales-owned payment records, linked to both invoice and party. There
        // is no generic Payments module yet; this mirrors purchase_payments
        // without creating a competing global payment system.
        Schema::create('sale_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('party_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->date('payment_date');
            $table->string('method', 16)->default('cash');
            $table->string('reference', 80)->nullable();
            $table->text('notes')->nullable();

            $table->timestamps();

            $table->index('sale_id', 'sale_payments_sale_id_index');
            $table->index('party_id', 'sale_payments_party_id_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_payments');
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
    }
};
