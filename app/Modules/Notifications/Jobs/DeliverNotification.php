<?php

namespace App\Modules\Notifications\Jobs;

use App\Modules\Notifications\Application\NotificationAccess;
use App\Modules\Notifications\Application\NotificationCatalog;
use App\Modules\Notifications\Infrastructure\NotificationRepository as Repo;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

final class DeliverNotification implements ShouldQueue
{
    use Dispatchable,InteractsWithQueue,Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(public string $tenantId, public string $deliveryId) {}

    public function handle(Repo $repo, NotificationAccess $access): void
    {
        if (! NotificationCatalog::enabled() || ! config('notifications.scheduler_enabled') || ! config('notifications.email_enabled')) {
            return;
        }
        // Claim before any network call. SMTP acceptance and DB commit cannot be made atomic.
        $claim = DB::transaction(function () use ($repo, $access) {
            $active = DB::table('tenants')->where('id', $this->tenantId)->lockForUpdate()->first()?->status === 'active';
            $m = $repo->message($this->tenantId, $this->deliveryId);
            if (! $m || $m->channel !== 'email' || $m->status !== 'queued') {
                return null;
            }
            $q = $repo->q($this->tenantId, 'notification_deliveries')->where('id', $m->id);
            $recipient = null;
            try {
                $rule = $repo->rule($this->tenantId, $m->rule_id);
                $target = $repo->target($this->tenantId, $m->target_type, $m->target_id);
                if ($active && $rule && $target && $rule->channel === 'email' && (string) $rule->site_id === (string) $m->site_id && $repo->preference($this->tenantId, $m->recipient_id) && (int) $m->attempts < config('notifications.max_email_attempts')) {
                    $info = NotificationCatalog::TRIGGERS[$rule->trigger_code] ?? null;
                    if ($info && ($info[2] !== 'event' || $m->created_at >= now()->subHours(config('notifications.event_hours'))->format('Y-m-d H:i:s.u'))) {
                        $token = $repo->condition($rule, $target, $info[2] === 'event' ? $m->source_token : null);
                        if ($token !== null && hash_equals($m->source_token, $token)) {
                            $recipient = $access->recipient($rule, $target, $m->recipient_id, $m->vendor_membership_id, true);
                        }
                    }
                }
            } catch (Throwable) {
                $recipient = null;
            }
            if (! $recipient || ! filter_var($recipient->email, FILTER_VALIDATE_EMAIL)) {
                $q->update(['status' => 'suppressed', 'last_error' => 'no_longer_eligible', 'next_attempt_at' => null, 'updated_at' => now()]);

                return null;
            }
            $token = (string) Str::uuid();
            $repo->q($this->tenantId, 'managed_notification_messages')->where('delivery_id', $m->id)->update(['claim_token' => $token, 'claimed_at' => now(), 'updated_at' => now()]);
            $q->update(['status' => 'sending', 'attempts' => DB::raw('attempts+1'), 'next_attempt_at' => null, 'updated_at' => now()]);

            return ['token' => $token, 'email' => $recipient->email];
        }, 3);
        if (! $claim) {
            return;
        }
        $sent = false;
        try {
            // Intentionally generic: no tenant, IDs, financial balances, custom body, tokens or deep links leave the app.
            $result = Mail::raw('You have a notification in JobWork360. Sign in using your usual trusted address to review it.', function ($message) use ($claim) {
                $message->to($claim['email'])->subject('JobWork360 notification');
            });
            $sent = $result !== null;
        } catch (Throwable) {/* provider may already have accepted it: do not auto retry */
        }
        DB::transaction(function () use ($repo, $claim, $sent) {
            DB::table('tenants')->where('id', $this->tenantId)->lockForUpdate()->first();
            $m = $repo->message($this->tenantId, $this->deliveryId);
            if (! $m || $m->status !== 'sending' || ! hash_equals((string) $m->claim_token, $claim['token'])) {
                return;
            }
            $repo->q($this->tenantId, 'notification_deliveries')->where('id', $m->id)->update(['status' => $sent ? 'delivered' : 'uncertain', 'delivered_at' => $sent ? now() : null, 'last_error' => $sent ? null : 'send_outcome_unknown', 'updated_at' => now()]);
            $repo->q($this->tenantId, 'managed_notification_messages')->where('delivery_id', $m->id)->update(['claim_token' => null, 'claimed_at' => null, 'updated_at' => now()]);
        }, 3);
    }
}
