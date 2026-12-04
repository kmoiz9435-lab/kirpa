<?php

namespace App\Policies;

use App\Models\ExpenseCategory;
use App\Models\User;

class ExpenseCategoryPolicy
{
    public function viewAny(?User $user): bool { return $this->admin($user); }
    public function view(?User $user, ExpenseCategory $c = null): bool { return $this->admin($user); }
    public function create(?User $user): bool { return $this->admin($user); }
    public function update(?User $user, ExpenseCategory $c = null): bool { return $this->admin($user); }
    public function delete(?User $user, ExpenseCategory $c = null): bool { return $this->admin($user); }

    private function admin(?User $user): bool
    {
        if ($user === null) return (bool) config('expenses.public_workspace', true);
        if (! $user->isActive()) return false;
        return $user->isSuperAdmin() || ! $user->role_id || $user->hasPermission('module.accounting');
    }
}
