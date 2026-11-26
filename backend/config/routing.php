<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted country header
    |--------------------------------------------------------------------------
    |
    | A country-level hint such as CF-IPCountry. It is read only when the request
    | comes from a proxy listed in TRUSTED_PROXIES. Every other copy is discarded.
    |
    */

    'country_header' => env('TRUSTED_COUNTRY_HEADER', 'CF-IPCountry'),

    /*
    |--------------------------------------------------------------------------
    | Demo country fixture
    |--------------------------------------------------------------------------
    |
    | Lets a fan switch the labelled demo location (US, AU, PT) without a real
    | edge signal. Turn it off for a deployment that sits behind a trusted proxy.
    |
    */

    'demo_fixture' => (bool) env('DEMO_COUNTRY_FIXTURE', true),

    /*
    |--------------------------------------------------------------------------
    | Demo app locales
    |--------------------------------------------------------------------------
    |
    | With the demo fixture on, a fan may override the app locale to try how a
    | region, or no region, changes the estimated origin and the links shared.
    |
    */

    'demo_locales' => [
        'en-US' => 'English (United States)',
        'pt-PT' => 'Português (Portugal)',
        'en' => 'English (no region)',
    ],

];
