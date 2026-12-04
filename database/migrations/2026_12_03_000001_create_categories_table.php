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
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('description', 255)->nullable();
            $table->timestamps();
        });

        // The Categories management page is intentionally out of scope for this
        // step. These minimal defaults keep the product form usable now.
        $now = now()->format('Y-m-d H:i:s');

        DB::table('categories')->insertOrIgnore([
            ['name' => 'General', 'description' => 'General merchandise', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Electronics', 'description' => 'Electronic devices and accessories', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Grocery', 'description' => 'Food and household consumables', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Hardware', 'description' => 'Tools and hardware supplies', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
