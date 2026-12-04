<?php

return [
    /*
     * The supplied shell has no login/roles yet. Keep true for the single
     * workspace demo; set false to require authentication once roles exist.
     */
    'public_workspace' => env('ACCOUNTING_PUBLIC_WORKSPACE', true),

    'per_page' => 15,
];
