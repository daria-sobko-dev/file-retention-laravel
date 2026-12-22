<?php

return [

    // How long an uploaded file lives before the purge command deletes it.
    // 1440 minutes = 24 hours. Set to 2 in .env to watch expiry happen in minutes.
    'ttl_minutes' => (int) env('FILE_TTL_MINUTES', 1440),

    // Maximum upload size in kilobytes (10 MB). PHP and nginx limits are set a bit
    // higher on purpose, so oversized files reach Laravel and get a clear message.
    'max_kb' => (int) env('FILE_MAX_KB', 10240),

    // Allowed types, checked against the real file content (finfo), not the name.
    'allowed_extensions' => ['pdf', 'docx'],
    'allowed_mimes' => [
        'application/pdf',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ],

    'disk' => 'uploads',

    // Where "file deleted" notifications go.
    'notify_email' => env('NOTIFY_EMAIL', 'admin@example.com'),

    // Queue connection for those notifications. RabbitMQ by default; "sync" is handy
    // for running the app without a broker (the email is then sent inside the request).
    'notification_connection' => env('NOTIFICATION_QUEUE_CONNECTION', 'rabbitmq'),

];
