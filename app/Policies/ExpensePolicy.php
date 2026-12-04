<?php

namespace App\Policies;

use App\Models\Expense;
use App\Models\User;

class ExpensePolicy
{
    public function viewAny(?User $user): bool { return $this->admin($user); }
    public function view(?User $user, Expense $expense): bool { return $this->admin($user); }
    public function create(?User $user): bool { return $this->admin($user); }
    public function update(?User $user, Expense $expense): bool { return $this->admin($user); }
    public function cancel(?User $user, Expense $expense): bool { return $this->admin($user); }
    public function delete(?User $user, Expense $expense): bool { return $this->admin($user); }

    private function admin(?User $user): bool
    {
        // Existing workspace model; honour module permission when present.
        if ($user === null) return (bool) config('expenses.public_workspace', config('settings.public_workspace', true));
        if (! $user->isActive()) return false;
        if ($user->isSuperAdmin()) return true;
        // reuse existing accounting/module permission; no-role workspace admin allowed
        return $user->hasPermission('module.accounting') || $user->hasPermission('module.payments') || ! $user->role_id;
    }
}
