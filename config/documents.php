<?php

return [
    'enabled' => (bool) env('JW_DOCUMENTS_ENABLED', false),
    'downloads' => (bool) env('JW_DOCUMENTS_DOWNLOADS_ENABLED', false),
    'disk' => env('JW_DOCUMENTS_DISK', 'compliance'),
    'max_kb' => (int) env('JW_DOCUMENTS_MAX_KB', 5120),
    'cleanup_grace_minutes' => (int) env('JW_DOCUMENTS_CLEANUP_GRACE_MINUTES', 60),
];
