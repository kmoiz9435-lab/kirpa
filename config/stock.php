<?php

return [
    /*
     * No login/roles exist in the supplied shell yet. Keep true for the single
     * workspace demo; set false to require an authenticated user for stock
     * adjustments and all stock pages once auth is available.
     */
    'public_workspace' => env('STOCK_PUBLIC_WORKSPACE', true),

    'per_page' => 15,
    'movements_per_page' => 20,
];
