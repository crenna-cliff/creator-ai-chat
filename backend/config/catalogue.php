<?php

declare(strict_types=1);

return [

    'path' => database_path('data/Nova_public_content_catalog.json'),

    /*
    |--------------------------------------------------------------------------
    | Unavailable cards
    |--------------------------------------------------------------------------
    |
    | Card ids that cannot be shared right now, for example a clip that was
    | removed. A share falls back along the card's fallback_card_id chain, to
    | the Twitch clips collection and then the channel.
    |
    */

    'unavailable' => [],

];
