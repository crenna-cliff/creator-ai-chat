<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted proxies
    |--------------------------------------------------------------------------
    |
    | A comma-separated list of proxy addresses (or "*"). Nothing is trusted when
    | empty, so a client can never supply its own country hint.
    |
    */

    'proxies' => env('TRUSTED_PROXIES') ?: null,

];
