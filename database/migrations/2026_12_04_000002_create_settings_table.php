<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Step 12 — Company settings (single-row key/value store + company fields). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            // Company information
            $table->string('company_name', 150)->nullable();
            $table->string('company_logo', 255)->nullable();
            $table->text('company_address')->nullable();
            $table->string('company_phone', 20)->nullable();
            $table->string('company_email', 150)->nullable();
            $table->string('company_website', 150)->nullable();
            $table->string('tax_registration_number', 100)->nullable(); // optional
            $table->string('currency', 8)->default('PKR');
            $table->string('date_format', 20)->default('d M Y');
            $table->string('timezone', 50)->default('Asia/Karachi');
            $table->timestamps();
        });

        // single-row convention: one blank row; defaults live in columns (no fake data)
        DB::table('settings')->insert([
            'company_name' => null, 'company_logo' => null, 'company_address' => null,
            'company_phone' => null, 'company_email' => null, 'company_website' => null,
            'tax_registration_number' => null, 'currency' => 'PKR', 'date_format' => 'd M Y',
            'timezone' => 'Asia/Karachi', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
