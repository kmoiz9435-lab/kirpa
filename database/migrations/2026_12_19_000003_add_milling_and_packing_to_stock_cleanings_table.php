<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_cleanings', function (Blueprint $table) {
            $table->boolean('has_milling')->default(false)->after('wastage_quantity');
            $table->decimal('milled_input_quantity', 14, 3)->default(0)->after('has_milling');
            $table->foreignId('dal_product_id')->nullable()->after('milled_input_quantity')->constrained('products')->nullOnDelete();
            $table->decimal('dal_quantity', 14, 3)->default(0)->after('dal_product_id');
            $table->foreignId('dal_byproduct_product_id')->nullable()->after('dal_quantity')->constrained('products')->nullOnDelete();
            $table->decimal('dal_byproduct_quantity', 14, 3)->default(0)->after('dal_byproduct_product_id');
            $table->decimal('milling_wastage_quantity', 14, 3)->default(0)->after('dal_byproduct_quantity');

            $table->string('packing_mode', 20)->default('loose')->after('milling_wastage_quantity');
            $table->foreignId('packed_product_id')->nullable()->after('packing_mode')->constrained('products')->nullOnDelete();
            $table->decimal('bag_weight', 14, 3)->nullable()->after('packed_product_id');
            $table->unsignedInteger('bag_count')->default(0)->after('bag_weight');
            $table->decimal('packed_quantity', 14, 3)->default(0)->after('bag_count');
            $table->decimal('loose_quantity', 14, 3)->default(0)->after('packed_quantity');
        });
    }

    public function down(): void
    {
        Schema::table('stock_cleanings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('packed_product_id');
            $table->dropConstrainedForeignId('dal_byproduct_product_id');
            $table->dropConstrainedForeignId('dal_product_id');
            $table->dropColumn([
                'has_milling',
                'milled_input_quantity',
                'dal_quantity',
                'dal_byproduct_quantity',
                'milling_wastage_quantity',
                'packing_mode',
                'bag_weight',
                'bag_count',
                'packed_quantity',
                'loose_quantity',
            ]);
        });
    }
};
