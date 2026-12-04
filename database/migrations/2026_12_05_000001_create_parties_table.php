<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('parties', function (Blueprint $table) {
            $table->id();
            $table->string('party_code', 32)->unique();
            $table->string('party_name', 150);
            $table->string('party_type', 10)->default('customer');
            $table->string('mobile', 20);
            $table->string('whatsapp', 20)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('city', 100)->nullable();
            $table->decimal('opening_receivable', 14, 2)->unsigned()->default(0);
            $table->decimal('opening_payable', 14, 2)->unsigned()->default(0);
            $table->text('notes')->nullable();
            $table->string('status', 10)->default('active');

            $table->timestamps();

            $table->index('party_name', 'parties_party_name_index');
            $table->index('mobile', 'parties_mobile_index');
            $table->index(['party_type', 'status'], 'parties_type_status_index');
            $table->index('status', 'parties_status_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('parties');
    }
};
