<?php

return [
    'disk' => 'message-attachments-private',
    'storage_prefix' => 'canonical-message-attachments/',
    'max_bytes' => 20 * 1024 * 1024,
    'clamd' => [
        'host' => env('CLAMD_HOST', '127.0.0.1'),
        'port' => (int) env('CLAMD_PORT', 3310),
        'connect_timeout_seconds' => (float) env('CLAMD_CONNECT_TIMEOUT_SECONDS', 2),
        'read_timeout_seconds' => (float) env('CLAMD_READ_TIMEOUT_SECONDS', 15),
        'chunk_bytes' => 8192,
    ],
];
