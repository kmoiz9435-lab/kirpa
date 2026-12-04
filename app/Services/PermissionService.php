<?php

namespace App\Services;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class PermissionService
{
    /** All module permissions grouped by module. */
    public function modules(): Collection
    {
        return Permission::query()->orderBy('module')->get()->groupBy('module');
    }

    public function permissions(): Collection
    {
        return Permission::query()->orderBy('module')->orderBy('name')->get();
    }

    public function roles(): Collection
    {
        return Role::query()->orderBy('name')->get();
    }

    /** Whether a user can manage users/roles/settings (Super Admin / User Management + Settings). */
    public function canManageUsers(?User $user): bool
    {
        if (! $user) return false;
        return $user->isSuperAdmin() || $user->hasPermission('module.user-management');
    }

    public function canManageSettings(?User $user): bool
    {
        if (! $user) return false;
        return $user->isSuperAdmin() || $user->hasPermission('module.settings');
    }

    public function canManageRoles(?User $user): bool
    {
        if (! $user) return false;
        return $user->isSuperAdmin() || $user->hasPermission('module.user-management');
    }

    public static function slug(string $name): string
    {
        return Str::slug($name);
    }
}
