<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_cleanings', function (Blueprint $table) {
            $table->string('status', 20)->default('pending')->after('loose_quantity');
            $table->timestamp('completed_at')->nullable()->after('status');
            $table->index('status', 'stock_cleanings_status_index');
        });

        DB::table('stock_cleanings')->update([
            'status' => 'completed',
            'completed_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::table('stock_cleanings', function (Blueprint $table) {
            $table->dropIndex('stock_cleanings_status_index');
            $table->dropColumn(['status', 'completed_at']);
        });
    }
};
