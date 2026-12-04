<?php

return [
    /*
     * The supplied base shell has no login/roles yet. Keep true for the single
     * workspace demo; set false once authentication is introduced.
     */
    'public_workspace' => env('PAYMENTS_PUBLIC_WORKSPACE', true),

    'per_page' => 15,
];
