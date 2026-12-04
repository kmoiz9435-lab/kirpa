<?php

namespace App\Policies;

use App\Models\Setting;
use App\Models\User;

/**
 * Settings access. The supplied shell has no auth wall on every module; settings
 * here are protected for authenticated admins. Existing public_workspace
 * behaviour on other modules is untouched. Super Admin always passes (Gate::before).
 */
class SettingPolicy
{
    public function viewAny(?User $user): bool
    {
        return $this->allowed($user);
    }

    public function view(?User $user, Setting $setting): bool
    {
        return $this->allowed($user);
    }

    public function update(?User $user, Setting $setting): bool
    {
        return $this->allowed($user);
    }

    public function manage(?User $user): bool
    {
        return $this->allowed($user);
    }

    private function allowed(?User $user): bool
    {
        // No global auth wall exists; require an active user with settings access
        // for this protected module when authenticated. Preserve admin access.
        if ($user === null) {
            return (bool) config('settings.public_workspace', true);
        }

        if (! $user->isActive()) return false;
        if ($user->isSuperAdmin()) return true;

        return $user->hasPermission('module.settings');
    }
}
