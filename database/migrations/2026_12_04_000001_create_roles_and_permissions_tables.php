<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Step 12 — Settings & User Permissions.
 *
 * No roles/permissions tables existed. Create them (not duplicating anything)
 * and reuse the existing `users` table/model + Laravel auth. Existing admin
 * access is preserved; per-module `public_workspace` behaviour is untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('slug', 100)->unique();
            $table->text('description')->nullable();
            $table->boolean('is_custom')->default(false);
            $table->string('status', 10)->default('active');
            $table->timestamps();

            $table->index('status', 'roles_status_index');
        });

        // Extend existing users (no duplicate user table).
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'phone')) {
                $table->string('phone', 20)->nullable()->after('email');
            }
            if (! Schema::hasColumn('users', 'status')) {
                $table->string('status', 10)->default('active')->after('phone');
            }
            if (! Schema::hasColumn('users', 'role_id')) {
                $table->foreignId('role_id')->nullable()->after('status')->constrained('roles')->nullOnDelete();
            }
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('slug', 100)->unique();
            $table->string('module', 60);
            $table->text('description')->nullable();
            $table->timestamps();

            $table->index('module', 'permissions_module_index');
        });

        Schema::create('permission_role', function (Blueprint $table) {
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->primary(['permission_id', 'role_id']);
        });
    }

    public function down(): void
    {
        // Drop users.role_id FK before dropping the referenced `roles` table.
        if (Schema::hasColumn('users', 'role_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropForeign(['role_id']);
            });
        }

        Schema::dropIfExists('permission_role');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');

        Schema::table('users', function (Blueprint $table) {
            foreach (['role_id', 'status', 'phone'] as $col) {
                if (Schema::hasColumn('users', $col)) $table->dropColumn($col);
            }
        });
    }
};
