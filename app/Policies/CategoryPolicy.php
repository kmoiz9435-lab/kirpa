<?php

namespace App\Policies;

use App\Models\Category;
use App\Models\User;

class CategoryPolicy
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

    public function view(?User $user, Category $category): bool
    {
        return $this->workspaceAdmin($user);
    }

    public function create(?User $user): bool
    {
        return $this->workspaceAdmin($user);
    }

    public function update(?User $user, Category $category): bool
    {
        return $this->workspaceAdmin($user);
    }

    public function delete(?User $user, Category $category): bool
    {
        return $this->workspaceAdmin($user);
    }
}
