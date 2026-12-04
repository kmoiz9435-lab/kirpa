<?php

namespace App\Policies;

use App\Models\Purchase;
use App\Models\User;

class PurchasePolicy
{
    private function workspaceAdmin(?User $user): bool
    {
        if ($user === null) {
            return (bool) config('purchases.public_workspace', true);
        }

        return true;
    }

    public function viewAny(?User $user): bool
    {
        return $this->workspaceAdmin($user);
    }

    public function view(?User $user, Purchase $purchase): bool
    {
        return $this->workspaceAdmin($user);
    }

    public function create(?User $user): bool
    {
        return $this->workspaceAdmin($user);
    }

    public function update(?User $user, Purchase $purchase): bool
    {
        return $this->workspaceAdmin($user);
    }

    public function cancel(?User $user, Purchase $purchase): bool
    {
        return $this->workspaceAdmin($user);
    }
}
