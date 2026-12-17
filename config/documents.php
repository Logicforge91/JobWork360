<?php

return [
    'enabled' => (bool) env('JW_DOCUMENTS_ENABLED', false),
    'downloads' => (bool) env('JW_DOCUMENTS_DOWNLOADS_ENABLED', false),
    'root' => storage_path('app/private/compliance'),
    'max_kb' => 5120,
];
