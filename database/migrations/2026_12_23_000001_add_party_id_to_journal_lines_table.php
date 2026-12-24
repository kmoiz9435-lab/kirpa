<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('journal_lines', 'party_id')) {
            Schema::table('journal_lines', function (Blueprint $table) {
                $table->foreignId('party_id')->nullable()->after('chart_account_id')->constrained('parties')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('journal_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('party_id');
        });
    }
};
