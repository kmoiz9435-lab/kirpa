<?php

return [
    /*
     * The supplied shell has no global login wall on modules (see per-module
     * `public_workspace`). Settings & User Management are protected; keep true
     * to preserve existing admin access in this workspace, set false to require
     * an authenticated admin with the relevant permission.
     */
    'public_workspace' => env('SETTINGS_PUBLIC_WORKSPACE', true),

    /* Default company currency / timezone when no setting is saved. */
    'default_currency' => env('DEFAULT_CURRENCY', 'PKR'),
    'default_timezone' => env('DEFAULT_TIMEZONE', 'Asia/Karachi'),
    'default_date_format' => env('DEFAULT_DATE_FORMAT', 'd M Y'),
];
