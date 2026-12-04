<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;

class RolePolicy
{
    public function viewAny(?User $user): bool { return $this->admin($user); }
    public function view(?User $user, Role $role): bool { return $this->admin($user); }
    public function create(?User $user): bool { return $this->admin($user); }
    public function update(?User $user, Role $role): bool { return $this->admin($user); }
    public function delete(?User $user, Role $role = null): bool { return $this->admin($user); }

    private function admin(?User $user): bool
    {
        if ($user === null) return (bool) config('settings.public_workspace', true);
        if (! $user->isActive()) return false;
        return $user->isSuperAdmin() || $user->hasPermission('module.user-management');
    }
}
