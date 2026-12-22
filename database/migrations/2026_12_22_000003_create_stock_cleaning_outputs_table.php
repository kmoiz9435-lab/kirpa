<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_cleaning_outputs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_cleaning_id')->constrained('stock_cleanings')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->string('output_type', 20)->default('cleaned'); // cleaned | byproduct | dal
            $table->decimal('quantity', 14, 3);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_cleaning_outputs');
    }
};
