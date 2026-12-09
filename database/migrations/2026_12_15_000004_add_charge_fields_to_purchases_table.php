<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            if (! Schema::hasColumn('purchases', 'freight_charges')) {
                $table->decimal('freight_charges', 14, 2)->default(0)->after('discount_amount');
            }
            if (! Schema::hasColumn('purchases', 'other_charges')) {
                $table->decimal('other_charges', 14, 2)->default(0)->after('freight_charges');
            }
        });
    }

    public function down(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            foreach (['freight_charges', 'other_charges'] as $column) {
                if (Schema::hasColumn('purchases', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
