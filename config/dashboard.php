<?php

return [
    // Where breach and recovery notices go when a rule has no notify_email of its own.
    'alert_recipient' => env('ALERT_RECIPIENT'),

    // Largest number of calls accepted by one batch request.
    'max_batch' => 500,
];
