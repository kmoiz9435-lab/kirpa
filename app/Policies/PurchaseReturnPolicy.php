<?php

namespace App\Policies;

use App\Models\PurchaseReturn;
use App\Models\User;

class PurchaseReturnPolicy
{
    private function workspaceUser(?User $user): bool
    {
        if ($user === null) {
            return (bool) config('returns.public_workspace', true);
        }

        return true;
    }

    public function viewAny(?User $user): bool
    {
        return $this->workspaceUser($user);
    }

    public function view(?User $user, PurchaseReturn $return): bool
    {
        return $this->workspaceUser($user);
    }

    public function create(?User $user): bool
    {
        return $this->workspaceUser($user);
    }

    public function update(?User $user, PurchaseReturn $return): bool
    {
        return $this->workspaceUser($user);
    }

    public function cancel(?User $user, PurchaseReturn $return): bool
    {
        return $this->workspaceUser($user);
    }

    public function approve(?User $user): bool
    {
        if ($user === null) {
            return (bool) config('returns.public_workspace', true);
        }

        return $user->isSuperAdmin() || $user->hasPermission('module.accounting');
    }
}
