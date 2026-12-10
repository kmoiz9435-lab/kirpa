<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['sales', 'purchases'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $dateColumn = $tableName === 'sales' ? 'sale_date' : 'purchase_date';

                if (! Schema::hasColumn($tableName, 'truck_no')) {
                    $table->string('truck_no', 60)->nullable()->after($dateColumn);
                }

                if (! Schema::hasColumn($tableName, 'is_pending_soda')) {
                    $table->boolean('is_pending_soda')->default(false)->after('status');
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['sales', 'purchases'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                foreach (['truck_no', 'is_pending_soda'] as $column) {
                    if (Schema::hasColumn($tableName, $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
