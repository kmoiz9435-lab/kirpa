<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mixed Unit Sales. A product keeps its single authoritative BASE stock unit
 * (products.unit_id) and existing quantity records are untouched. Optional
 * `product_units` rows add extra sellable/buyable units with a conversion
 * factor TO the base unit. Per-line unit info is stored; stock always uses one
 * accurate base quantity. No duplicate unit table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->string('unit_name', 60);              // display name e.g. Katta
            $table->string('unit_short_name', 20)->nullable();
            $table->decimal('conversion_factor', 14, 5);  // 1 this unit = N base units (e.g. 50 KG)
            $table->boolean('is_base')->default(false);
            $table->string('status', 10)->default('active');
            $table->timestamps();

            $table->unique(['product_id', 'unit_id'], 'product_units_product_unit_unique');
            $table->index('product_id', 'product_units_product_index');
            $table->index('status', 'product_units_status_index');
        });

        foreach (['sale_items', 'purchase_items'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->unsignedBigInteger('unit_id')->nullable();
                $t->string('unit_name', 60)->nullable();
                $t->decimal('unit_conversion', 14, 5)->default(1);      // 1 line unit = N base units
                $t->decimal('original_quantity', 14, 3)->nullable();    // qty as entered
                $t->decimal('base_quantity', 14, 3)->nullable();        // converted to base unit (stock deduction)
                $t->string('base_unit_name', 60)->nullable();
            });
        }

        // returns also record unit info (apply same conversion); concurrent tables guarded
        foreach (['sale_return_items', 'purchase_return_items'] as $table) {
            if (Schema::hasTable($table)) {
                Schema::table($table, function (Blueprint $t) use ($table) {
                    if (! Schema::hasColumn($table, 'unit_id')) $t->unsignedBigInteger('unit_id')->nullable();
                    if (! Schema::hasColumn($table, 'unit_name')) $t->string('unit_name', 60)->nullable();
                    if (! Schema::hasColumn($table, 'unit_conversion')) $t->decimal('unit_conversion', 14, 5)->default(1);
                    if (! Schema::hasColumn($table, 'base_quantity')) $t->decimal('base_quantity', 14, 3)->nullable();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['sale_items', 'purchase_items'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                foreach (['unit_id','unit_name','unit_conversion','original_quantity','base_quantity','base_unit_name'] as $c) {
                    if (Schema::hasColumn($t->getTable(), $c)) $t->dropColumn($c);
                }
            });
        }
        Schema::dropIfExists('product_units');
    }
};
