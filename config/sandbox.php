<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Sandbox webhook delay
    |--------------------------------------------------------------------------
    |
    | Time, in seconds, between an `initialize` call and the queued webhook
    | dispatch for non-card rails (NIP / USSD / QR). The OutcomeResolver
    | proposes a per-outcome delay; this value is the upper bound applied on
    | top of it. Set to 0 in tests for instantaneous delivery.
    |
    */

    'webhook_delay_seconds' => env('SANDBOX_WEBHOOK_DELAY_SECONDS', 3),

];
