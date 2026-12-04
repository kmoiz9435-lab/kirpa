<?php

namespace App\Policies;

use App\Models\SaleReturn;
use App\Models\User;

class SaleReturnPolicy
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

    public function view(?User $user, SaleReturn $return): bool
    {
        return $this->workspaceUser($user);
    }

    public function create(?User $user): bool
    {
        return $this->workspaceUser($user);
    }

    public function update(?User $user, SaleReturn $return): bool
    {
        return $this->workspaceUser($user);
    }

    public function cancel(?User $user, SaleReturn $return): bool
    {
        return $this->workspaceUser($user);
    }

    /** Approval posts accounting, so it needs accounting authority. */
    public function approve(?User $user): bool
    {
        if ($user === null) {
            return (bool) config('returns.public_workspace', true);
        }

        return $user->isSuperAdmin() || $user->hasPermission('module.accounting');
    }
}
