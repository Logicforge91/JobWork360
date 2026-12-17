<?php

namespace App\Modules\Notifications\Application;

use App\Modules\Notifications\Infrastructure\NotificationRepository as Repo;
use App\Modules\Notifications\Jobs\DeliverNotification;
use Illuminate\Support\Facades\DB;
use Throwable;

final class NotificationEngine
{
    public function __construct(private Repo $repo, private NotificationAccess $access) {}

    private function active($tenant): bool
    {
        return DB::table('tenants')->where('id', $tenant)->lockForUpdate()->first()?->status === 'active';
    }

    private function delivery(object $rule, object $target, array $recipient, string $token, string $channel, string $subject, string $body): bool
    {
        $identity = ['tenant_id' => $rule->tenant_id, 'rule_id' => $rule->rule_id, 'recipient_id' => $recipient['member'], 'target_type' => $target->type, 'target_id' => $target->id, 'window_key' => $token, 'channel' => $channel];
        if (DB::table('notification_deliveries')->where($identity)->exists()) {
            return false;
        }
        $inApp = $channel === 'in_app';
        $id = DB::table('notification_deliveries')->insertGetId($identity + ['status' => $inApp ? 'delivered' : 'queued', 'attempts' => 0, 'next_attempt_at' => $inApp ? null : now(), 'delivered_at' => $inApp ? now() : null, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('managed_notification_messages')->insert(['tenant_id' => $rule->tenant_id, 'delivery_id' => $id, 'site_id' => $target->site_id, 'template_id' => $rule->template_id, 'vendor_membership_id' => $recipient['vendor_member'], 'subject' => $subject, 'body' => $body, 'source_token' => $token, 'created_at' => now(), 'updated_at' => now()]);

        return true;
    }

    private function notify(object $rule, object $target, string $token): int
    {
        $data = ['target_id' => $target->id, 'status' => $target->status, 'due_date' => $target->due ?? '—', 'event' => NotificationCatalog::TRIGGERS[$rule->trigger_code][0]];
        $subject = NotificationCatalog::render($rule->subject, $data);
        $body = NotificationCatalog::render($rule->body, $data);
        abort_if(mb_strlen($subject) > 160 || mb_strlen($body) > 2000, 409, 'Rendered template exceeds limits.');
        $n = 0;
        foreach ($this->access->recipients($rule, $target) as $r) {
            if (! $this->delivery($rule, $target, $r, $token, 'in_app', $subject, $body)) {
                continue;
            }
            $n++;
            if ($rule->channel === 'email' && config('notifications.email_enabled') && $this->repo->preference($rule->tenant_id, $r['member'])) {
                $this->delivery($rule, $target, $r, $token, 'email', 'JobWork360 notification', 'Sign in to JobWork360 to view a notification.');
            }
        }

return $n;
    }

    private function events(): array
    {
        $count = $errors = 0;
        $batch = DB::table('outbox_events')->where('event_type', 'like', 'jw.notify.%')->where('status', 'pending')->where('available_at', '<=', now())->orderBy('id')->limit((int) config('notifications.events_per_tick'))->get(['id', 'tenant_id']);
        foreach ($batch as $candidate) {
            try {
                $count += DB::transaction(function () use ($candidate) {
                    $active = $this->active($candidate->tenant_id);
                    $q = $this->repo->q($candidate->tenant_id, 'outbox_events')->where('id', $candidate->id)->where('status', 'pending');
                    $e = (clone $q)->where('available_at', '<=', now())->lockForUpdate()->first();
                    if (! $e) {
                        return 0;
                    }
                    $trigger = substr($e->event_type, strlen('jw.notify.'));
                    $info = NotificationCatalog::TRIGGERS[$trigger] ?? null;
                    $n = 0;
                    if (! $active || ! $info || $info[2] !== 'event' || ! NotificationCatalog::available($trigger) || $e->created_at < now()->subHours(config('notifications.event_hours'))->format('Y-m-d H:i:s.u')) {
                        $q->update(['status' => 'discarded', 'updated_at' => now()]);

                        return 0;
                    }
                    $data = json_decode($e->payload, true, 512, JSON_THROW_ON_ERROR);
                    abort_unless(is_string($data['target_id'] ?? null) && preg_match('/^[1-9][0-9]{0,19}$/D', $data['target_id']) && is_string($data['source_token'] ?? null), 409);
                    $target = $this->repo->target($e->tenant_id, $info[1], $data['target_id']);
                    if ($target) {
                        $rules = $this->repo->rules($e->tenant_id)->where('m.site_id', $target->site_id)->where('r.trigger_code', $trigger)->where('r.enabled', 1)->where('r.updated_at', '<=', $e->created_at)->orderBy('m.id')->get();
                        foreach ($rules as $rule) {
                            $token = $this->repo->condition($rule, $target, $data['source_token']);
                            if ($token !== null) {
                                $n += $this->notify($rule, $target, $token);
                            }
                        }
                    }
                    $q->update(['status' => 'published', 'attempts' => DB::raw('attempts+1'), 'published_at' => now(), 'last_error' => null, 'updated_at' => now()]);

                    return $n;
                }, 3);
            } catch (Throwable) {
                $errors++;
                DB::transaction(function () use ($candidate) {
                    $this->active($candidate->tenant_id);
                    $q = $this->repo->q($candidate->tenant_id, 'outbox_events')->where('id', $candidate->id)->where('status', 'pending')->where('available_at', '<=', now());
                    $e = (clone $q)->lockForUpdate()->first();
                    if (! $e) {
                        return;
                    }
                    $attempt = (int) $e->attempts + 1;
                    $q->update(['attempts' => $attempt, 'status' => $attempt >= 3 ? 'failed' : 'pending', 'available_at' => now()->addMinutes(5 * $attempt), 'last_error' => 'notification_generation_failed', 'updated_at' => now()]);
                }, 3);
            }
        }

return [$count, $errors];
    }

    private function scans(): array
    {
        $count = $errors = 0;
        $batch = DB::table('managed_notification_rules as m')->join('notification_rules as r', fn ($j) => $j->on('r.tenant_id', '=', 'm.tenant_id')->on('r.id', '=', 'm.rule_id'))->where('r.enabled', 1)->where('m.next_scan_at', '<=', now())->orderBy('m.next_scan_at')->orderBy('m.id')->limit((int) config('notifications.rules_per_tick'))->get(['m.tenant_id', 'm.rule_id']);
        foreach ($batch as $candidate) {
            try {
                $count += DB::transaction(function () use ($candidate) {
                    $active = $this->active($candidate->tenant_id);
                    $rule = $this->repo->rule($candidate->tenant_id, $candidate->rule_id);
                    if (! $rule || ! $rule->enabled || ! $rule->next_scan_at || $rule->next_scan_at > now()->format('Y-m-d H:i:s.u')) {
                        return 0;
                    }
                    $q = $this->repo->q($rule->tenant_id, 'managed_notification_rules')->where('rule_id', $rule->rule_id);
                    if (! $active || ! NotificationCatalog::available($rule->trigger_code) || ! $this->repo->q($rule->tenant_id, 'sites')->where('id', $rule->site_id)->where('status', 'active')->exists()) {
                        $q->update(['next_scan_at' => now()->addHour(), 'last_error' => 'scope_unavailable', 'updated_at' => now()]);

                        return 0;
                    }
                    $info = NotificationCatalog::TRIGGERS[$rule->trigger_code];
                    if ($info[2] === 'event') {
                        $q->update(['next_scan_at' => null, 'updated_at' => now()]);

                        return 0;
                    }
                    $limit = (int) config('notifications.targets_per_scan');
                    $rows = $this->repo->targets($rule)->where('id', '>', $rule->scan_after_id)->orderBy('id')->limit($limit)->get(['id']);
                    $n = 0;
                    foreach ($rows as $row) {
                        $target = $this->repo->target($rule->tenant_id, $info[1], $row->id);
                        if (! $target) {
                            continue;
                        }$token = $this->repo->condition($rule, $target);
                        if ($token !== null) {
                            $n += $this->notify($rule, $target, $token);
                        }
                    }
                    $more = $rows->count() === $limit;
                    $q->update(['scan_after_id' => $more ? $rows->last()->id : 0, 'next_scan_at' => $more ? now()->addMinute() : now()->addMinutes(5), 'last_error' => null, 'updated_at' => now()]);

                    return $n;
                }, 3);
            } catch (Throwable) {
                $errors++;
                DB::transaction(function () use ($candidate) {
                    $this->active($candidate->tenant_id);
                    $q = $this->repo->q($candidate->tenant_id, 'managed_notification_rules')->where('rule_id', $candidate->rule_id)->where('next_scan_at', '<=', now());
                    $q->update(['next_scan_at' => now()->addHour(), 'last_error' => 'scan_failed', 'updated_at' => now()]);
                }, 3);
            }
        }

return [$count, $errors];
    }

    private function queueEmails(): array
    {
        if (! config('notifications.email_enabled')) {
            return [0, 0];
        }
        $count = $errors = 0;
        $batch = DB::table('notification_deliveries as d')->join('managed_notification_messages as m', fn ($j) => $j->on('m.tenant_id', '=', 'd.tenant_id')->on('m.delivery_id', '=', 'd.id'))->where('d.channel', 'email')->where('d.status', 'queued')->where('d.next_attempt_at', '<=', now())->orderBy('d.id')->limit((int) config('notifications.emails_per_tick'))->get(['d.id', 'd.tenant_id']);
        foreach ($batch as $candidate) {
            $claimed = DB::transaction(function () use ($candidate) {
                $this->active($candidate->tenant_id);

                return $this->repo->q($candidate->tenant_id, 'notification_deliveries')->where('id', $candidate->id)->where('status', 'queued')->where('next_attempt_at', '<=', now())->update(['next_attempt_at' => now()->addMinutes(5), 'updated_at' => now()]);
            }, 3);
            if (! $claimed) {
                continue;
            }
            try {
                DeliverNotification::dispatch((string) $candidate->tenant_id, (string) $candidate->id)->onQueue('jw-notifications');
                $count++;
            } catch (Throwable) {
                $errors++; /* durable queued state is picked up on a later tick */
            }
        }

return [$count, $errors];
    }

    private function recover(): void
    {
        $stale = DB::table('managed_notification_messages as m')->join('notification_deliveries as d', fn ($j) => $j->on('m.tenant_id', '=', 'd.tenant_id')->on('m.delivery_id', '=', 'd.id'))->where('d.status', 'sending')->where('m.claimed_at', '<=', now()->subMinutes(config('notifications.sending_lease_minutes')))->limit(100)->get(['m.tenant_id', 'm.delivery_id']);
        foreach ($stale as $row) {
            DB::transaction(function () use ($row) {
                $this->active($row->tenant_id);
                $m = $this->repo->message($row->tenant_id, $row->delivery_id);
                if ($m && $m->status === 'sending' && $m->claimed_at <= now()->subMinutes(config('notifications.sending_lease_minutes'))->format('Y-m-d H:i:s.u')) {
                    $this->repo->q($row->tenant_id, 'notification_deliveries')->where('id', $row->delivery_id)->update(['status' => 'uncertain', 'last_error' => 'send_outcome_unknown', 'updated_at' => now()]);
                }
            }, 3);
        }
    }

    public function run(): array
    {
        if (! NotificationCatalog::enabled() || ! config('notifications.scheduler_enabled')) {
            return ['in_app' => 0, 'queued' => 0, 'errors' => 0];
        }
        $this->recover();
        [$events,$e] = $this->events();
        [$scans,$s] = $this->scans();
        [$queued,$q] = $this->queueEmails();

        return ['in_app' => $events + $scans, 'queued' => $queued, 'errors' => $e + $s + $q];
    }
}
