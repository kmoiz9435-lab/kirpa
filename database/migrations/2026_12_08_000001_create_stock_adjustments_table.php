<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Adjustment records only. Current quantity and history remain in the
        // existing product_stocks / stock_movements tables from Step 3.
        Schema::create('stock_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('adjustment_type', 10);
            $table->decimal('quantity', 14, 3);
            $table->decimal('previous_quantity', 14, 3);
            $table->decimal('new_quantity', 14, 3);
            $table->string('reason', 100);
            $table->date('adjustment_date');
            $table->text('remarks')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            $table->timestamps();

            $table->index('product_id', 'stock_adjustments_product_id_index');
            $table->index('adjustment_date', 'stock_adjustments_date_index');
            $table->index('adjustment_type', 'stock_adjustments_type_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_adjustments');
    }
};
