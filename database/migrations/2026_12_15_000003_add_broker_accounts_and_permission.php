<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adds Broker Commission Payable (1310) and Broker Commission Expense (4200)
 * to the existing chart_of_accounts, and registers the Brokers module
 * permission if roles/permissions are already seeded.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now()->format('Y-m-d H:i:s');

        if (Schema::hasTable('chart_of_accounts')) {
            DB::table('chart_of_accounts')->insertOrIgnore([
                [
                    'code' => '1310',
                    'name' => 'Broker Commission Payable',
                    'account_type' => 'liability',
                    'status' => 'active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'code' => '4200',
                    'name' => 'Broker Commission Expense',
                    'account_type' => 'expense',
                    'status' => 'active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);
        }

        if (Schema::hasTable('permissions') && DB::table('permissions')->exists()) {
            DB::table('permissions')->insertOrIgnore([
                'name' => 'Brokers',
                'slug' => 'module.brokers',
                'module' => 'brokers',
                'description' => 'Access to Brokers',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $permissionId = DB::table('permissions')->where('slug', 'module.brokers')->value('id');

            if ($permissionId && Schema::hasTable('roles') && Schema::hasTable('permission_role')) {
                $roleIds = DB::table('roles')
                    ->whereIn('slug', ['super-admin', 'admin', 'manager', 'accountant', 'sales-staff', 'purchase-staff'])
                    ->pluck('id');

                foreach ($roleIds as $roleId) {
                    DB::table('permission_role')->insertOrIgnore([
                        'permission_id' => $permissionId,
                        'role_id' => $roleId,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('permissions')) {
            $permissionId = DB::table('permissions')->where('slug', 'module.brokers')->value('id');
            if ($permissionId && Schema::hasTable('permission_role')) {
                DB::table('permission_role')->where('permission_id', $permissionId)->delete();
            }
            DB::table('permissions')->where('slug', 'module.brokers')->delete();
        }

        if (Schema::hasTable('chart_of_accounts')) {
            DB::table('chart_of_accounts')->whereIn('code', ['1310', '4200'])->delete();
        }
    }
};
