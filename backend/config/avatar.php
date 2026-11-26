<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Allowed avatar hosts
    |--------------------------------------------------------------------------
    |
    | Hosts an https avatar_url may point at, as a comma separated list in
    | AVATAR_ALLOWED_HOSTS. Empty by default, so every URL is refused until a
    | host is named here. The AI assistant never uses the photo.
    |
    */

    'allowed_hosts' => array_values(array_filter(
        array_map(fn (string $host): string => strtolower(trim($host)), explode(',', (string) env('AVATAR_ALLOWED_HOSTS', ''))),
        fn (string $host): bool => $host !== '',
    )),

    'max_length' => 2048,

];
