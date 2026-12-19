<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cheques', function (Blueprint $table) {
            $table->id();
            $table->string('cheque_number', 60);
            $table->string('cheque_type', 20)->default('received'); // received | issued
            $table->foreignId('party_id')->constrained('parties')->restrictOnDelete();
            $table->foreignId('cash_account_id')->nullable()->constrained('cash_accounts')->nullOnDelete();
            $table->string('bank_name', 120)->nullable();
            $table->date('issue_date');
            $table->date('cheque_date');
            $table->decimal('amount', 14, 2);
            $table->string('status', 20)->default('pending'); // pending | deposited | cleared | bounced | cancelled
            $table->timestamp('cleared_at')->nullable();
            $table->string('bounced_reason', 255)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'cheque_date'], 'cheques_status_date_index');
            $table->index('cheque_number', 'cheques_number_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cheques');
    }
};
