<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Return state lives with the source invoices/lines so remaining returnable
 * quantity is always one query away and the original document is preserved.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['sales', 'purchases'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                if (! Schema::hasColumn($blueprint->getTable(), 'return_status')) {
                    $blueprint->string('return_status', 12)->default('none');
                }
                if (! Schema::hasColumn($blueprint->getTable(), 'returned_amount')) {
                    $blueprint->decimal('returned_amount', 14, 2)->default(0);
                }
            });
        }

        foreach (['sale_items', 'purchase_items'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                if (! Schema::hasColumn($blueprint->getTable(), 'returned_quantity')) {
                    $blueprint->decimal('returned_quantity', 14, 3)->default(0);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['sale_items', 'purchase_items'] as $table) {
            if (Schema::hasColumn($table, 'returned_quantity')) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn('returned_quantity'));
            }
        }

        foreach (['sales', 'purchases'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                foreach (['returned_amount', 'return_status'] as $column) {
                    if (Schema::hasColumn($blueprint->getTable(), $column)) {
                        $blueprint->dropColumn($column);
                    }
                }
            });
        }
    }
};
