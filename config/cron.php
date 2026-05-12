<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cron-trigger token
    |--------------------------------------------------------------------------
    |
    | Shared secret required as `?token=` on the `/cron/queue/run` endpoint.
    | The endpoint silently 404s without a matching token.
    |
    */

    'token' => env('CRON_TOKEN', ''),

];
