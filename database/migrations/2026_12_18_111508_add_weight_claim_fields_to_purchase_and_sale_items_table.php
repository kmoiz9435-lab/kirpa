<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['purchase_items', 'sale_items'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->decimal('gross_weight', 12, 3)->nullable()->after('quantity');
                $table->decimal('tare_weight', 12, 3)->nullable()->after('gross_weight');
                $table->decimal('claim_weight', 12, 3)->nullable()->after('tare_weight');
                $table->decimal('net_weight', 12, 3)->nullable()->after('claim_weight');
                $table->string('rate_type', 16)->default('kg')->after('net_weight');
                $table->decimal('claim_rate', 12, 2)->default(0)->after('rate_type');
            });
        }
    }

    public function down(): void
    {
        foreach (['purchase_items', 'sale_items'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn([
                    'gross_weight',
                    'tare_weight',
                    'claim_weight',
                    'net_weight',
                    'rate_type',
                    'claim_rate',
                ]);
            });
        }
    }
};
