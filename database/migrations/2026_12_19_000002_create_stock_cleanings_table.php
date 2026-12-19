<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_cleanings', function (Blueprint $table) {
            $table->id();
            $table->string('batch_number', 40)->unique();
            $table->date('cleaning_date');
            $table->foreignId('source_product_id')->constrained('products')->restrictOnDelete();
            $table->decimal('input_quantity', 14, 3);
            $table->foreignId('cleaned_product_id')->constrained('products')->restrictOnDelete();
            $table->decimal('cleaned_quantity', 14, 3);
            $table->foreignId('byproduct_product_id')->nullable()->constrained('products')->restrictOnDelete();
            $table->decimal('byproduct_quantity', 14, 3)->default(0);
            $table->decimal('wastage_quantity', 14, 3)->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('cleaning_date', 'stock_cleanings_date_index');
            $table->index('source_product_id', 'stock_cleanings_source_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_cleanings');
    }
};
