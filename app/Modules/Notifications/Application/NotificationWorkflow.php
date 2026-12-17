<?php

namespace App\Modules\Notifications\Application;

use App\Modules\Notifications\Infrastructure\NotificationRepository as Repo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class NotificationWorkflow
{
    public function __construct(private Repo $repo, private NotificationAccess $access) {}

    private function locked($tenant): void
    {
        abort_unless(NotificationCatalog::enabled() && DB::table('tenants')->where('id', $tenant)->lockForUpdate()->first()?->status === 'active', 404);
    }

    private function audit(Request $r, object $w, string $action, string $type, $id, string $reason, ?string $site = null): void
    {
        DB::table('audit_events')->insert(['tenant_id' => $w->tenant_id, 'actor_user_id' => $r->user()->id, 'membership_id' => $w->membership_id, 'site_id' => $site, 'action_code' => 'notify.'.$action, 'resource_type' => $type, 'resource_id' => $id, 'correlation_id' => (string) Str::uuid(), 'reason' => $reason, 'occurred_at' => now()]);
    }

    private function write(Request $r, object $w, ?string $permission, string $op, array $data, \Closure $fn, bool $vendor = false): string
    {
        return DB::transaction(function () use ($r, $w, $permission, $op, $data, $fn, $vendor) {
            $this->locked($w->tenant_id);
            $w = $this->access->fresh($r, $w, $vendor);
            if ($permission) {
                $this->access->permission($w, $permission);
            }
            $key = $r->validate(['request_key' => 'required|uuid'])['request_key'];
            $hash = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
            $old = $this->repo->q($w->tenant_id, 'idempotency_requests')->where('membership_id', $w->membership_id)->where('operation', 'notify.'.$op)->where('request_key', $key)->first();
            if ($old) {
                abort_unless($old->status === 'completed' && hash_equals($old->payload_hash, $hash), 409, 'Request key reused.');

                return (string) $old->result_id;
            }
            $id = $fn($w);
            DB::table('idempotency_requests')->insert(['tenant_id' => $w->tenant_id, 'membership_id' => $w->membership_id, 'operation' => 'notify.'.$op, 'request_key' => $key, 'payload_hash' => $hash, 'status' => 'completed', 'result_type' => 'notification', 'result_id' => $id, 'expires_at' => now()->addDays(7)]);

            return (string) $id;
        }, 3);
    }

    public function template(Request $r, object $w, array $i): string
    {
        NotificationCatalog::validateText($i['subject']);
        NotificationCatalog::validateText($i['body']);

        return $this->write($r, $w, 'rpt-06.manageTemplates', 'template.create', $i, function ($w) use ($r, $i) {
            $q = $this->repo->q($w->tenant_id, 'managed_notification_templates');
            abort_if($q->count() >= config('notifications.template_limit'), 409, 'Template limit reached.');
            abort_if($q->where('name', $i['name'])->exists(), 409, 'Template name already exists.');
            $id = DB::table('managed_notification_templates')->insertGetId($i + ['tenant_id' => $w->tenant_id, 'created_by' => $w->membership_id, 'created_at' => now(), 'updated_at' => now()]);
            $this->audit($r, $w, 'template.created', 'notification_template', $id, 'Immutable plain-text template created');

            return $id;
        });
    }

    public function createRule(Request $r, object $w, array $i): string
    {
        $info = NotificationCatalog::info($i['trigger']);
        $threshold = (int) $i['threshold'];
        abort_unless(match ($info[2]) {
            'event' => $threshold === 0,'date' => $threshold >= 0 && $threshold <= 30,'hours' => $threshold >= 1 && $threshold <= 168
        }, 422, 'Invalid trigger threshold.');
        abort_unless(($i['audience'] === 'role' && ! empty($i['role_id'])) || ($i['audience'] === 'vendor' && $info[3] && empty($i['role_id'])), 422, 'Unsupported audience or missing role.');

        return $this->write($r, $w, 'rpt-02.createReminder', 'rule.create', $i, function ($w) use ($r, $i, $info, $threshold) {
            $this->access->site($w, $i['site_id']);
            abort_if($this->repo->q($w->tenant_id, 'managed_notification_rules')->count() >= config('notifications.rule_limit'), 409, 'Rule limit reached.');
            $this->repo->q($w->tenant_id, 'managed_notification_templates')->where('id', $i['template_id'])->first() ?? abort(404);
            $role = null;
            if ($i['audience'] === 'role') {
                $role = $this->repo->q($w->tenant_id, 'roles')->where('id', $i['role_id'] ?? 0)->where('status', 'active')->first() ?? abort(404);
            }
            $duplicate = $this->repo->rules($w->tenant_id)->where('m.site_id', $i['site_id'])->where('r.trigger_code', $i['trigger'])->where('m.audience', $i['audience'])->where('m.template_id', $i['template_id'])->where('m.threshold', $threshold)->where('r.channel', $i['channel']);
            $role ? $duplicate->where('r.recipient_role_id', $role->id) : $duplicate->whereNull('r.recipient_role_id');
            abort_if($duplicate->exists(), 409, 'An identical rule already exists.');
            // Newly created rules start PAUSED. A separate operator-reviewed activation is required.
            $id = DB::table('notification_rules')->insertGetId(['tenant_id' => $w->tenant_id, 'rule_code' => 'jw.notify.'.Str::uuid(), 'trigger_code' => $i['trigger'], 'timing_json' => json_encode(['threshold' => $threshold, 'unit' => $info[2]], JSON_THROW_ON_ERROR), 'recipient_role_id' => $role?->id, 'channel' => $i['channel'], 'enabled' => 0, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('managed_notification_rules')->insert(['tenant_id' => $w->tenant_id, 'rule_id' => $id, 'site_id' => $i['site_id'], 'template_id' => $i['template_id'], 'created_by' => $w->membership_id, 'audience' => $i['audience'], 'threshold' => $threshold, 'next_scan_at' => null, 'created_at' => now(), 'updated_at' => now()]);
            $this->audit($r, $w, 'rule.created', 'notification_rule', $id, 'Paused rule created', (string) $i['site_id']);

            return $id;
        });
    }

    public function toggle(Request $r, object $w, string $id, array $i): string
    {
        return $this->write($r, $w, 'rpt-02.updateReminder', 'rule.toggle.'.$id, $i, function ($w) use ($r, $id, $i) {
            $rule = $this->repo->rule($w->tenant_id, $id) ?? abort(404);
            $this->access->site($w, $rule->site_id);
            abort_unless((int) $rule->row_version === (int) $i['version'], 409, 'Rule changed. Reload.');
            $enabled = $i['state'] === 'active';
            $next = null;
            if ($enabled) {
                $info = NotificationCatalog::info($rule->trigger_code);
                $next = $info[2] === 'event' ? null : now();
            }
            $this->repo->q($w->tenant_id, 'notification_rules')->where('id', $id)->update(['enabled' => (int) $enabled, 'updated_at' => now()]);
            $this->repo->q($w->tenant_id, 'managed_notification_rules')->where('rule_id', $id)->update(['row_version' => DB::raw('row_version+1'), 'scan_after_id' => 0, 'next_scan_at' => $next, 'last_error' => null, 'updated_at' => now()]);
            $this->audit($r, $w, 'rule.'.$i['state'], 'notification_rule', $id, $i['reason'], (string) $rule->site_id);

            return $id;
        });
    }

    public function preference(Request $r, object $w, bool $vendor, array $i): string
    {
        return $this->write($r, $w, $vendor ? null : 'rpt-02.listMyNotifications', 'preference.'.$w->membership_id, $i, function ($w) use ($r, $i) {
            $q = $this->repo->q($w->tenant_id, 'managed_notification_preferences')->where('membership_id', $w->membership_id);
            if ($q->exists()) {
                $q->update(['email_opt_in' => (bool) $i['email_opt_in'], 'updated_at' => now()]);
            } else {
                DB::table('managed_notification_preferences')->insert(['tenant_id' => $w->tenant_id, 'membership_id' => $w->membership_id, 'email_opt_in' => (bool) $i['email_opt_in'], 'created_at' => now(), 'updated_at' => now()]);
            }
            $this->audit($r, $w, 'preference.changed', 'membership', $w->membership_id, $i['email_opt_in'] ? 'Email opt-in' : 'Email opt-out');

            return $w->membership_id;
        }, $vendor);
    }

    public function markRead(Request $r, object $w, string $id, bool $vendor): void
    {
        DB::transaction(function () use ($r, $w, $id, $vendor) {
            $this->locked($w->tenant_id);
            $w = $this->access->fresh($r, $w, $vendor, false);
            if (! $vendor) {
                $this->access->permission($w, 'rpt-02.listMyNotifications');
            }
            $m = $this->repo->message($w->tenant_id, $id) ?? abort(404);
            abort_unless($m->channel === 'in_app' && $m->status === 'delivered' && $this->access->own($w, $m, $vendor), 404);
            $this->repo->q($w->tenant_id, 'managed_notification_messages')->where('delivery_id', $id)->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);
        }, 3);
    }

    public function retry(Request $r, object $w, string $id, array $i): string
    {
        return $this->write($r, $w, 'rpt-02.retryNotification', 'delivery.retry.'.$id, $i, function ($w) use ($r, $id, $i) {
            $m = $this->repo->message($w->tenant_id, $id) ?? abort(404);
            $this->access->site($w, $m->site_id);
            abort_unless($m->channel === 'email' && $m->status === 'uncertain' && (int) $m->attempts === (int) $i['attempts'] && (int) $m->attempts < config('notifications.max_email_attempts'), 409, 'Delivery cannot be retried.');
            abort_unless(config('notifications.email_enabled'), 409, 'Email is disabled.');
            $rule = $this->repo->rule($w->tenant_id, $m->rule_id) ?? abort(404);
            $info = NotificationCatalog::info($rule->trigger_code);
            $this->access->permission($w, $info[4]);
            $target = $this->repo->target($w->tenant_id, $m->target_type, $m->target_id) ?? abort(404);
            abort_unless($this->repo->preference($w->tenant_id,$m->recipient_id) && $this->access->recipient($rule,$target,$m->recipient_id,$m->vendor_membership_id,true),409,'Recipient no longer eligible.');
            // The operator must attest the provider did not accept the earlier send. SMTP cannot guarantee exactly-once.
            $this->repo->q($w->tenant_id,'notification_deliveries')->where('id',$id)->update(['status' => 'queued', 'next_attempt_at' => now(), 'last_error' => null, 'updated_at' => now()]);
            $this->repo->q($w->tenant_id,'managed_notification_messages')->where('delivery_id',$id)->update(['claim_token' => null, 'claimed_at' => null, 'updated_at' => now()]);
            $this->audit($r,$w,'delivery.retry','notification_delivery',$id,$i['reason'],(string) $m->site_id);

            return $id;
        });
    }
}
