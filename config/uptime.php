<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Notification Email
    |--------------------------------------------------------------------------
    | The email address to receive up/down alert notifications.
    | Set NOTIFICATION_EMAIL in your .env file.
    */
    'notification_email' => env('NOTIFICATION_EMAIL'),

    /*
    |--------------------------------------------------------------------------
    | Ping Timeout
    |--------------------------------------------------------------------------
    | Seconds to wait for a response before treating the site as down.
    | Increase for slow networks; keep low enough to not stall the queue.
    */
    'ping_timeout' => (int) env('PING_TIMEOUT', 30),
];
