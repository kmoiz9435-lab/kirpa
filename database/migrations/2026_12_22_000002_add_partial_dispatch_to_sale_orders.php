<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_order_items', function (Blueprint $table) {
            $table->decimal('delivered_quantity', 14, 3)->default(0)->after('quantity');
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('sale_order_id')->nullable()->after('party_id')->constrained('sale_orders')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sale_order_id');
        });

        Schema::table('sale_order_items', function (Blueprint $table) {
            $table->dropColumn('delivered_quantity');
        });
    }
};
