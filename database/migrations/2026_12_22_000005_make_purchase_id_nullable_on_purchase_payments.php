<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_payments', function (Blueprint $table) {
            $table->unsignedBigInteger('purchase_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Keep nullable to avoid failing on existing advance payment rows.
    }
};
