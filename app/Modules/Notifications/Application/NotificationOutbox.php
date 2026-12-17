<?php

namespace App\Modules\Notifications\Application;

use Illuminate\Support\Facades\DB;

final class NotificationOutbox
{
    // Called in the SAME transaction as an approved managed business command.
    // Generic audit text, financial data and addresses must never enter the event payload.
    public static function record(object $w, string $trigger, string $type, $target, string $token): void
    {
        if (! NotificationCatalog::enabled()) {
            return;
        }
        abort_unless(isset(NotificationCatalog::TRIGGERS[$trigger]) && NotificationCatalog::TRIGGERS[$trigger][1] === $type && NotificationCatalog::TRIGGERS[$trigger][2] === 'event', 409);
        $key = 'notify:'.$trigger.':'.$target.':'.$token;
        if (DB::table('outbox_events')->where('tenant_id', $w->tenant_id)->where('event_key', $key)->exists()) {
            return;
        }
        DB::table('outbox_events')->insert([
            'tenant_id' => $w->tenant_id, 'event_key' => $key,
            'event_type' => 'jw.notify.'.$trigger, 'payload' => json_encode(['target_id' => (string) $target, 'source_token' => $token], JSON_THROW_ON_ERROR),
            'status' => 'pending', 'available_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
