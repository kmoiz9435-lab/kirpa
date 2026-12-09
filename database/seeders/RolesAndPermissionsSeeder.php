<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Step 12 — seed system roles + module-wise permissions (not business data). */
class RolesAndPermissionsSeeder extends Seeder
{
    public const MODULES = [
        'Dashboard', 'Products', 'Categories', 'Units', 'Parties', 'Brokers', 'Purchases', 'Sales', 'Stock',
        'Payments', 'Party Ledger', 'Accounting', 'Reports', 'User Management', 'Settings',
    ];

    public const ROLES = [
        'Super Admin', 'Admin', 'Manager', 'Accountant', 'Sales Staff', 'Purchase Staff', 'Inventory Staff',
    ];

    public function run(): void
    {
        // Permissions (one module-access permission per module)
        $permissionIds = [];
        foreach (self::MODULES as $module) {
            $slug = Str::slug($module);
            $perm = Permission::firstOrCreate(
                ['slug' => 'module.'.$slug],
                ['name' => $module, 'module' => $slug, 'description' => 'Access to '.$module]
            );
            $permissionIds[$slug] = $perm->id;
        }

        // Roles
        foreach (self::ROLES as $name) {
            Role::firstOrCreate(['slug' => Str::slug($name)], ['name' => $name, 'is_custom' => false, 'status' => 'active']);
        }

        $superAdmin = Role::where('slug', 'super-admin')->first();
        $admin = Role::where('slug', 'admin')->first();

        // Super Admin + Admin: all module permissions
        foreach (array_values($permissionIds) as $id) {
            $superAdmin?->permissions()->syncWithoutDetaching([$id]);
            $admin?->permissions()->syncWithoutDetaching([$id]);
        }

        // Convenience subsets for non-admin roles
        $this->grant('manager', ['dashboard','products','categories','units','parties','brokers','purchases','sales','stock','payments','party-ledger','accounting','reports'], $permissionIds);
        $this->grant('accountant', ['dashboard','brokers','purchases','sales','payments','party-ledger','accounting','reports'], $permissionIds);
        $this->grant('sales-staff', ['dashboard','sales','parties','brokers','products','payments'], $permissionIds);
        $this->grant('purchase-staff', ['dashboard','purchases','parties','brokers','products','payments'], $permissionIds);
        $this->grant('inventory-staff', ['dashboard','products','categories','units','stock'], $permissionIds);
    }

    private function grant(string $roleSlug, array $modules, array $permissionIds): void
    {
        $role = Role::where('slug', $roleSlug)->first();
        if (! $role) return;
        foreach ($modules as $m) {
            if (isset($permissionIds[$m])) $role->permissions()->syncWithoutDetaching([$permissionIds[$m]]);
        }
    }
}
