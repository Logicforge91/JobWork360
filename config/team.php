<?php

return [
    'enabled' => (bool) env('JW_TEAM_ENABLED', false),
    'write_mfa_minutes' => 15,
    'invitation_hours' => 48,
    'catalogue' => json_decode(file_get_contents(__DIR__.'/team-catalogue.json'), true, 512, JSON_THROW_ON_ERROR),
];
