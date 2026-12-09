<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            if (! Schema::hasColumn('sales', 'freight_charges')) {
                $table->decimal('freight_charges', 14, 2)->default(0)->after('discount_amount');
            }
            if (! Schema::hasColumn('sales', 'other_charges')) {
                $table->decimal('other_charges', 14, 2)->default(0)->after('freight_charges');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            foreach (['freight_charges', 'other_charges'] as $column) {
                if (Schema::hasColumn('sales', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
