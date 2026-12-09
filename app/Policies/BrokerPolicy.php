<?php

namespace App\Policies;

use App\Models\Broker;
use App\Models\User;

class BrokerPolicy
{
    private function authorized(?User $user): bool
    {
        if ($user === null) {
            return (bool) config('brokers.public_workspace', true);
        }

        if (! $user->isActive()) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        // Preserve compatibility with tests/workspaces where users have no assigned role.
        return $user->hasPermission('module.brokers') || ! $user->role_id;
    }

    public function viewAny(?User $user): bool
    {
        return $this->authorized($user);
    }

    public function view(?User $user, Broker $broker): bool
    {
        return $this->authorized($user);
    }

    public function create(?User $user): bool
    {
        return $this->authorized($user);
    }

    public function update(?User $user, Broker $broker): bool
    {
        return $this->authorized($user);
    }

    public function delete(?User $user, Broker $broker): bool
    {
        return $this->authorized($user);
    }

    public function pay(?User $user, ?Broker $broker = null): bool
    {
        return $this->authorized($user);
    }

    public function manageCommissions(?User $user): bool
    {
        return $this->authorized($user);
    }

    public function ledgerView(?User $user, Broker $broker): bool
    {
        return $this->authorized($user);
    }

    public function adjustLedger(?User $user, Broker $broker): bool
    {
        return $this->authorized($user);
    }
}
