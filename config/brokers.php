<?php

return [
    /* Existing workspace model; honours module.brokers permission when role-gated. */
    'public_workspace' => env('BROKERS_PUBLIC_WORKSPACE', true),
    'per_page' => 15,
    'commission_basis' => 'grand_total',
    'adjust_commission_on_return' => true,
];
