<?php

return [
    /*
     * The supplied base shell has no login/roles yet. While this is true the
     * single workspace administrator may manage parties. Set to false once
     * authentication is introduced to require a logged-in user.
     */
    'public_workspace' => env('PARTIES_PUBLIC_WORKSPACE', true),

    'per_page' => 15,
];
