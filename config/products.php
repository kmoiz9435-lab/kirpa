<?php

return [
    /*
     * The provided base shell has no authentication yet. While this is true,
     * the single workspace administrator may manage products. Set to false in
     * a deployed installation so only authenticated users pass ProductPolicy.
     */
    'public_workspace' => env('PRODUCTS_PUBLIC_WORKSPACE', true),

    'image_disk' => env('PRODUCTS_IMAGE_DISK', 'public'),
    'image_max_kb' => 2048,
    'per_page' => 15,
];
