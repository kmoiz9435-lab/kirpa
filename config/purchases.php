<?php

return [
    /*
     * No login/roles exist in the supplied shell yet. Keep this true for the
     * single workspace demo; set false once authentication is available.
     */
    'public_workspace' => env('PURCHASES_PUBLIC_WORKSPACE', true),

    'per_page' => 15,
];
