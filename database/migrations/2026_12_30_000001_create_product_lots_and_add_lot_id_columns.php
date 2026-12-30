<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_lots')) {
            Schema::create('product_lots', function (Blueprint $table) {
                $table->id();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->string('lot_number', 80);
                $table->date('mfg_date')->nullable();
                $table->date('expiry_date')->nullable();
                $table->decimal('purchase_price', 14, 2)->nullable();
                $table->text('notes')->nullable();
                $table->string('status', 20)->default('active');
                $table->timestamps();

                $table->unique(['product_id', 'lot_number'], 'product_lots_product_lot_unique');
            });
        }

        if (! Schema::hasColumn('warehouse_stocks', 'lot_id')) {
            Schema::table('warehouse_stocks', function (Blueprint $table) {
                $table->foreignId('lot_id')->nullable()->after('product_id')->constrained('product_lots')->nullOnDelete();
                $table->unique(['warehouse_id', 'product_id', 'lot_id'], 'warehouse_stocks_wh_prod_lot_unique');
                $table->dropUnique('warehouse_stocks_unique');
            });
        }

        $tables = [
            'stock_movements',
            'purchase_items',
            'sale_items',
            'purchase_return_items',
            'sale_return_items',
            'stock_transfer_items',
            'stock_adjustments',
            'stock_cleanings',
        ];

        foreach ($tables as $tableName) {
            if (Schema::hasTable($tableName) && ! Schema::hasColumn($tableName, 'lot_id')) {
                Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                    if (Schema::hasColumn($tableName, 'product_id')) {
                        $table->foreignId('lot_id')->nullable()->after('product_id')->constrained('product_lots')->nullOnDelete();
                    } else {
                        $table->foreignId('lot_id')->nullable()->constrained('product_lots')->nullOnDelete();
                    }
                });
            }
        }
    }

    public function down(): void
    {
        $tables = [
            'stock_cleanings',
            'stock_adjustments',
            'stock_transfer_items',
            'sale_return_items',
            'purchase_return_items',
            'sale_items',
            'purchase_items',
            'stock_movements',
        ];

        foreach ($tables as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'lot_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropConstrainedForeignId('lot_id');
                });
            }
        }

        Schema::table('warehouse_stocks', function (Blueprint $table) {
            $table->dropUnique('warehouse_stocks_wh_prod_lot_unique');
            $table->dropConstrainedForeignId('lot_id');
            $table->unique(['warehouse_id', 'product_id'], 'warehouse_stocks_unique');
        });

        Schema::dropIfExists('product_lots');
    }
};
