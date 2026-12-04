<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();
            $table->string('description', 255)->nullable();
            $table->timestamps();
        });

        // Minimum default measuring units. No Units management page is built
        // in this step; these rows simply feed the product form select.
        $now = now()->format('Y-m-d H:i:s');

        DB::table('units')->insertOrIgnore([
            ['name' => 'PCS', 'description' => 'Pieces', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'KG', 'description' => 'Kilogram', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'BOX', 'description' => 'Box', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'METER', 'description' => 'Meter', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('units');
    }
};
