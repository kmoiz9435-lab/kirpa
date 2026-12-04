<?php

namespace App\Policies;

use App\Models\Unit;
use App\Models\User;

class UnitPolicy
{
    private function workspaceAdmin(?User $user): bool
    {
        if ($user === null) {
            return (bool) config('taxonomy.public_workspace', true);
        }

        return true;
    }

    public function viewAny(?User $user): bool
    {
        return $this->workspaceAdmin($user);
    }

    public function view(?User $user, Unit $unit): bool
    {
        return $this->workspaceAdmin($user);
    }

    public function create(?User $user): bool
    {
        return $this->workspaceAdmin($user);
    }

    public function update(?User $user, Unit $unit): bool
    {
        return $this->workspaceAdmin($user);
    }

    public function delete(?User $user, Unit $unit): bool
    {
        return $this->workspaceAdmin($user);
    }
}
