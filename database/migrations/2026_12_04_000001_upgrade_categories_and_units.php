<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Expand the minimal lookup tables created in Step 3 into fully managed
     * category/unit catalogues without losing any existing rows or breaking
     * the foreign keys from products (which reference the primary keys only).
     */
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->renameColumn('name', 'category_name');
            $table->string('category_code', 50)->default('');
            $table->string('status', 10)->default('active');
        });

        Schema::table('units', function (Blueprint $table) {
            $table->renameColumn('name', 'unit_name');
            $table->string('short_name', 20)->default('');
            $table->string('status', 10)->default('active');
        });

        $now = now()->format('Y-m-d H:i:s');

        // Give every pre-existing category a readable, unique code.
        foreach (DB::table('categories')->get(['id', 'category_name']) as $category) {
            $base = strtoupper(trim(preg_replace('/[^A-Za-z0-9]+/', '_', $category->category_name), '_')) ?: 'CAT';
            $code = $base;
            $suffix = 2;

            while (DB::table('categories')
                ->where('category_code', $code)
                ->where('id', '!=', $category->id)
                ->exists()) {
                $code = $base.'_'.$suffix++;
            }

            DB::table('categories')->where('id', $category->id)->update([
                'category_code' => $code,
                'status' => 'active',
            ]);
        }

        // Convert Step 3's short-form unit names into the canonical defaults.
        $legacyUnits = [
            'PCS' => ['unit_name' => 'Pieces', 'short_name' => 'PCS'],
            'KG' => ['unit_name' => 'Kilogram', 'short_name' => 'KG'],
            'BOX' => ['unit_name' => 'Box', 'short_name' => 'BOX'],
            'METER' => ['unit_name' => 'Meter', 'short_name' => 'MTR'],
        ];

        foreach (DB::table('units')->get(['id', 'unit_name', 'description']) as $unit) {
            $current = strtoupper($unit->unit_name);
            $canonical = $legacyUnits[$current] ?? null;

            // Also recognise canonical full names so a rollback followed by a
            // fresh migrate stays idempotent and never duplicates a unit.
            if (! $canonical) {
                foreach ($this->defaultUnits() as $default) {
                    if ($current === strtoupper($default['unit_name']) || $current === $default['short_name']) {
                        $canonical = $default;
                        break;
                    }
                }
            }

            if ($canonical) {
                DB::table('units')->where('id', $unit->id)->update([
                    'unit_name' => $canonical['unit_name'],
                    'short_name' => $canonical['short_name'],
                    'description' => $unit->description ?: $canonical['description'],
                    'status' => 'active',
                ]);
            } else {
                DB::table('units')->where('id', $unit->id)->update([
                    'short_name' => $this->uniqueShortName($unit->unit_name),
                    'status' => 'active',
                ]);
            }
        }

        // Insert only the defaults that are not already present. updateOrInsert
        // keeps existing IDs (and therefore every product relationship).
        foreach ($this->defaultUnits() as $default) {
            DB::table('units')->updateOrInsert(
                ['short_name' => $default['short_name']],
                [
                    'unit_name' => $default['unit_name'],
                    'description' => $default['description'],
                    'status' => 'active',
                    'updated_at' => $now,
                ]
            );
        }

        Schema::table('categories', function (Blueprint $table) {
            $table->unique('category_code', 'categories_category_code_unique');
            $table->index('status', 'categories_status_index');
            $table->index('category_name', 'categories_name_lookup_index');
        });

        Schema::table('units', function (Blueprint $table) {
            $table->unique('short_name', 'units_short_name_unique');
            $table->index('status', 'units_status_index');
            $table->index('unit_name', 'units_name_lookup_index');
        });
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropUnique('categories_category_code_unique');
            $table->dropIndex('categories_status_index');
            $table->dropIndex('categories_name_lookup_index');
        });

        Schema::table('units', function (Blueprint $table) {
            $table->dropUnique('units_short_name_unique');
            $table->dropIndex('units_status_index');
            $table->dropIndex('units_name_lookup_index');
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn(['category_code', 'status']);
            $table->renameColumn('category_name', 'name');
        });

        Schema::table('units', function (Blueprint $table) {
            $table->dropColumn(['short_name', 'status']);
            $table->renameColumn('unit_name', 'name');
        });
    }

    private function defaultUnits(): array
    {
        return [
            ['unit_name' => 'Pieces', 'short_name' => 'PCS', 'description' => 'Pieces'],
            ['unit_name' => 'Kilogram', 'short_name' => 'KG', 'description' => 'Kilogram'],
            ['unit_name' => 'Gram', 'short_name' => 'GM', 'description' => 'Gram'],
            ['unit_name' => 'Liter', 'short_name' => 'LTR', 'description' => 'Liter'],
            ['unit_name' => 'Meter', 'short_name' => 'MTR', 'description' => 'Meter'],
            ['unit_name' => 'Box', 'short_name' => 'BOX', 'description' => 'Box'],
            ['unit_name' => 'Dozen', 'short_name' => 'DOZ', 'description' => 'Dozen'],
            ['unit_name' => 'Packet', 'short_name' => 'PKT', 'description' => 'Packet'],
        ];
    }

    private function uniqueShortName(string $name): string
    {
        $base = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $name) ?: 'UNIT', 0, 20));
        $short = $base;
        $suffix = 2;

        while (DB::table('units')->where('short_name', $short)->exists()) {
            $short = substr($base, 0, 17).'_'.$suffix++;
        }

        return $short;
    }
};
