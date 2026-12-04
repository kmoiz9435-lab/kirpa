<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(?User $user): bool { return $this->admin($user); }
    public function view(?User $user, User $model): bool { return $this->admin($user); }
    public function create(?User $user): bool { return $this->admin($user); }
    public function update(?User $user, User $model): bool { return $this->admin($user); }
    public function delete(?User $user, User $model): bool { return $this->admin($user) && $user?->id !== $model->id; }

    private function admin(?User $user): bool
    {
        if ($user === null) return (bool) config('settings.public_workspace', true);
        if (! $user->isActive()) return false;
        return $user->isSuperAdmin() || $user->hasPermission('module.user-management');
    }
}
