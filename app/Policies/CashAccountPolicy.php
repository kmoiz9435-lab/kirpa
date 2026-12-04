<?php

namespace App\Policies;

use App\Models\CashAccount;
use App\Models\User;

class CashAccountPolicy
{
    private function workspaceAdmin(?User $user): bool
    {
        if ($user === null) {
            return (bool) config('payments.public_workspace', true);
        }

        return true;
    }

    public function viewAny(?User $user): bool
    {
        return $this->workspaceAdmin($user);
    }

    public function view(?User $user, CashAccount $account): bool
    {
        return $this->workspaceAdmin($user);
    }

    public function create(?User $user): bool
    {
        return $this->workspaceAdmin($user);
    }

    public function update(?User $user, CashAccount $account): bool
    {
        return $this->workspaceAdmin($user);
    }

    public function delete(?User $user, CashAccount $account): bool
    {
        return $this->workspaceAdmin($user);
    }
}
