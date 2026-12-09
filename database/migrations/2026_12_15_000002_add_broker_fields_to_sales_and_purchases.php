<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['sales', 'purchases'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->foreignId('broker_id')->nullable()->constrained('brokers')->restrictOnDelete();
                $blueprint->string('broker_commission_type', 12)->nullable();
                $blueprint->decimal('broker_commission_rate', 12, 4)->default(0);
                $blueprint->decimal('broker_commission_amount', 14, 2)->default(0);
                $blueprint->index('broker_id', $blueprint->getTable().'_broker_id_index');
            });
        }
    }

    public function down(): void
    {
        foreach (['sales', 'purchases'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) use ($table) {
                if (Schema::hasColumn($table, 'broker_id')) {
                    $blueprint->dropConstrainedForeignId('broker_id');
                }
                foreach (['broker_commission_type', 'broker_commission_rate', 'broker_commission_amount'] as $column) {
                    if (Schema::hasColumn($table, $column)) {
                        $blueprint->dropColumn($column);
                    }
                }
            });
        }
    }
};
