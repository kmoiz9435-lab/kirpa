<?php

namespace App\Policies;

use App\Models\Sale;
use App\Models\User;

class SalePolicy
{
    private function workspaceAdmin(?User $user): bool
    {
        if ($user === null) {
            return (bool) config('sales.public_workspace', true);
        }

        return true;
    }

    public function viewAny(?User $user): bool
    {
        return $this->workspaceAdmin($user);
    }

    public function view(?User $user, Sale $sale): bool
    {
        return $this->workspaceAdmin($user);
    }

    public function create(?User $user): bool
    {
        return $this->workspaceAdmin($user);
    }

    public function update(?User $user, Sale $sale): bool
    {
        return $this->workspaceAdmin($user);
    }

    public function cancel(?User $user, Sale $sale): bool
    {
        return $this->workspaceAdmin($user);
    }
}
