<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Exported web app entry point
    |--------------------------------------------------------------------------
    |
    | The Expo web export is copied into public/ at image build time. Any
    | non-API path that is not a static file is answered with this document so
    | that deep links reach the client-side router.
    |
    */

    'index' => env('SPA_INDEX_PATH', public_path('index.html')),

];
