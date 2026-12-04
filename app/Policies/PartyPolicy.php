<?php

namespace App\Policies;

use App\Models\Party;
use App\Models\User;

class PartyPolicy
{
    private function workspaceAdmin(?User $user): bool
    {
        if ($user === null) {
            return (bool) config('parties.public_workspace', true);
        }

        return true;
    }

    public function viewAny(?User $user): bool
    {
        return $this->workspaceAdmin($user);
    }

    public function view(?User $user, Party $party): bool
    {
        return $this->workspaceAdmin($user);
    }

    public function create(?User $user): bool
    {
        return $this->workspaceAdmin($user);
    }

    public function update(?User $user, Party $party): bool
    {
        return $this->workspaceAdmin($user);
    }

    public function delete(?User $user, Party $party): bool
    {
        return $this->workspaceAdmin($user);
    }

    /* Ledger & accounting abilities (Gate resolves by model class). */
    private function accountingAdmin(?User $user): bool
    {
        return $user !== null || (bool) config('accounting.public_workspace', true);
    }

    public function ledgerViewAny(?User $user): bool
    {
        return $this->accountingAdmin($user);
    }

    public function ledgerView(?User $user, Party $party): bool
    {
        return $this->accountingAdmin($user);
    }

    public function adjustLedger(?User $user, Party $party): bool
    {
        return $this->accountingAdmin($user);
    }

    public function manageJournal(?User $user): bool
    {
        return $this->accountingAdmin($user);
    }
}
