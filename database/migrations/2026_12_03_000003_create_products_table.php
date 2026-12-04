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
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('product_name', 150);
            $table->string('sku', 64)->unique();
            $table->string('barcode', 64)->nullable()->unique();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->decimal('purchase_price', 12, 2)->unsigned()->default(0);
            $table->decimal('sale_price', 12, 2)->unsigned()->default(0);
            $table->decimal('opening_stock', 14, 3)->unsigned()->default(0);
            $table->decimal('minimum_stock', 14, 3)->unsigned()->default(0);
            $table->string('description', 1000)->nullable();
            $table->string('product_image', 255)->nullable();
            $table->string('status', 10)->default('active');

            $table->timestamps();

            $table->index('product_name', 'products_product_name_index');
            $table->index(['category_id', 'status'], 'products_category_status_index');
            $table->index('status', 'products_status_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
