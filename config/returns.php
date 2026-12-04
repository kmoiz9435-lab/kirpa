<?php

return [
    /*
     * The supplied workspace has no login screen yet. While this is true the
     * single workspace administrator may approve returns, matching the existing
     * sales/purchases/accounting public-workspace behaviour. Set to false once
     * authentication is enabled: approvals then require an authenticated user
     * with the accounting "manageJournal" ability (or a super admin).
     */
    'public_workspace' => env('RETURNS_PUBLIC_WORKSPACE', true),

    'per_page' => 15,
];
