<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

class ProductPolicy
{
    /**
     * The supplied base shell has no login/roles yet. `public_workspace`
     * intentionally allows the single administrator to use the module during
     * this step. Authenticated users pass until role checks are introduced.
     */
    private function workspaceAdmin(?User $user): bool
    {
        if ($user === null) {
            return (bool) config('products.public_workspace', true);
        }

        return true;
    }

    public function viewAny(?User $user): bool
    {
        return $this->workspaceAdmin($user);
    }

    public function view(?User $user, Product $product): bool
    {
        return $this->workspaceAdmin($user);
    }

    public function create(?User $user): bool
    {
        return $this->workspaceAdmin($user);
    }

    public function update(?User $user, Product $product): bool
    {
        return $this->workspaceAdmin($user);
    }

    public function delete(?User $user, Product $product): bool
    {
        return $this->workspaceAdmin($user);
    }

    /* Stock & Inventory abilities are kept here because Gate resolves policies
       by model class, and stock pages operate on Product records. */
    public function stockViewAny(?User $user): bool
    {
        return $user !== null || (bool) config('stock.public_workspace', true);
    }

    public function stockView(?User $user, Product $product): bool
    {
        return $this->stockViewAny($user);
    }

    public function adjust(?User $user, Product $product): bool
    {
        return $this->stockViewAny($user);
    }
}
