<?php

return [
    /* Existing workspace model; no separate auth wall. */
    'public_workspace' => env('EXPENSES_PUBLIC_WORKSPACE', true),
    'per_page' => 15,
];
