<?php

namespace App\Modules\Notifications\Infrastructure;

use App\Modules\Billing\Application\BillingService;
use App\Modules\Billing\Application\DecimalMoney as Money;
use App\Modules\Notifications\Application\NotificationCatalog as Catalog;
use Illuminate\Support\Facades\DB;

final class NotificationRepository
{
    public function q($tenant, string $table)
    {
        return DB::table($table)->where('tenant_id', $tenant);
    }

    public function rules($tenant)
    {
        return DB::table('managed_notification_rules as m')
            ->join('notification_rules as r', fn ($j) => $j->on('r.tenant_id', '=', 'm.tenant_id')->on('r.id', '=', 'm.rule_id'))
            ->join('managed_notification_templates as t', fn ($j) => $j->on('t.tenant_id', '=', 'm.tenant_id')->on('t.id', '=', 'm.template_id'))
            ->where('m.tenant_id', $tenant)
            ->select('m.*', 'r.rule_code', 'r.trigger_code', 'r.recipient_role_id', 'r.channel', 'r.enabled', 't.name as template_name', 't.subject', 't.body');
    }

    public function rule($tenant, $id): ?object
    {
        return $this->rules($tenant)->where('m.rule_id', $id)->first();
    }

    public function messages($tenant)
    {
        return DB::table('notification_deliveries as d')
            ->join('managed_notification_messages as m', fn ($j) => $j->on('m.tenant_id', '=', 'd.tenant_id')->on('m.delivery_id', '=', 'd.id'))
            ->where('d.tenant_id', $tenant)->select('d.*', 'm.site_id', 'm.template_id', 'm.vendor_membership_id', 'm.subject', 'm.body', 'm.source_token', 'm.read_at', 'm.claimed_at', 'm.claim_token');
    }

    public function message($tenant, $id): ?object
    {
        return $this->messages($tenant)->where('d.id', $id)->first();
    }

    public function preference($tenant, $member): bool
    {
        return (bool) $this->q($tenant, 'managed_notification_preferences')->where('membership_id', $member)->value('email_opt_in');
    }

    public function targets(object $rule)
    {
        $tenant = $rule->tenant_id;
        $code = $rule->trigger_code;
        $info = Catalog::TRIGGERS[$code] ?? null;
        if (! $info) {
            return null;
        }
        if ($info[1] === 'job_order') {
            $q = $this->q($tenant, 'job_orders')->where('site_id', $rule->site_id)->whereIn('id', $this->q($tenant, 'managed_job_workflows')->select('job_id'));

            return $code === 'job_approval' ? $q->where('status', 'submitted') : $q->whereIn('status', ['approved', 'released', 'accepted', 'in_progress', 'partially_received']);
        }
        $q = $this->q($tenant, 'vendor_invoices')->whereIn('id', $this->q($tenant, 'managed_vendor_invoices')->where('site_id', $rule->site_id)->select('invoice_id'))->where('currency', 'INR');

        return $code === 'invoice_approval' ? $q->where('status', 'matched') : $q->where('status', 'approved');
    }

    // Rehydrate from current managed source rows; never trust an event or browser-provided scope.
    public function target($tenant, string $type, $id): ?object
    {
        if ($type === 'job_order') {
            $j = $this->q($tenant, 'job_orders')->where('id', $id)->whereIn('id', $this->q($tenant, 'managed_job_workflows')->select('job_id'))->first();
            if (! $j) {
                return null;
            }
            $rev = $this->q($tenant, 'job_revisions')->where('job_id', $id)->orderByDesc('revision_no')->first();
            if (! $rev) {
                return null;
            }
            if (! $this->q($tenant, 'sites')->where('id', $j->site_id)->where('status', 'active')->exists()) {
                return null;
            }

            return (object) ['id' => $j->id, 'site_id' => $j->site_id, 'vendor_id' => $j->vendor_id, 'status' => $j->status, 'due' => $rev->due_date, 'token' => (string) $rev->id,
                'published' => $rev->status === 'approved' && $rev->approved_at !== null && in_array($j->status, ['approved', 'released', 'accepted', 'in_progress', 'partially_received', 'completed', 'closed'], true),
                'pending' => $j->status === 'submitted' && $rev->status === 'submitted', 'pending_since' => $rev->updated_at, 'excluded' => [(string) $rev->created_by], 'revision_no' => $rev->revision_no, 'type' => $type];
        }
        if ($type !== 'vendor_invoice') {
            return null;
        }
        $i = $this->q($tenant, 'vendor_invoices')->where('id', $id)->where('currency', 'INR')->first();
        $m = $this->q($tenant, 'managed_vendor_invoices')->where('invoice_id', $id)->first();
        if (! $i || ! $m) {
            return null;
        }
        $j = $this->q($tenant, 'job_orders')->where('id', $m->job_id)->where('status', 'closed')->whereIn('id', $this->q($tenant, 'managed_job_workflows')->select('job_id'))->first();
        if (! $j || (string) $j->site_id !== (string) $m->site_id || (string) $j->vendor_id !== (string) $i->vendor_id) {
            return null;
        }
        $site = $this->q($tenant, 'sites')->where('id', $j->site_id)->where('status', 'active')->first();
        if (! $site || (string) $site->legal_entity_id !== (string) $i->legal_entity_id) {
            return null;
        }

        return (object) ['id' => $i->id, 'site_id' => $j->site_id, 'vendor_id' => $i->vendor_id, 'status' => $i->status, 'due' => null, 'token' => 'approved',
            'published' => $i->status === 'approved', 'pending' => $i->status === 'matched', 'pending_since' => $i->updated_at,
            'excluded' => array_filter(array_map('strval', [$m->created_by, $m->submitted_by, $m->matched_by])), 'revision_no' => 1, 'type' => $type, 'invoice' => $i];
    }

    // Return a stable source token when the current rule condition is true.
    public function condition(object $rule, object $target, ?string $eventToken = null): ?string
    {
        if ((int) $rule->enabled !== 1 || ! Catalog::available($rule->trigger_code) || (string) $target->site_id !== (string) $rule->site_id) {
            return null;
        }
        $code = $rule->trigger_code;
        $info = Catalog::TRIGGERS[$code];
        if ($target->type !== $info[1]) {
            return null;
        }
        if ($info[2] === 'event') {
            return $target->published && $eventToken !== null && hash_equals($target->token, $eventToken) ? $eventToken : null;
        }
        if ($info[2] === 'hours') {
            if (! $target->pending || ! $target->pending_since || $target->pending_since > now()->subHours((int) $rule->threshold)->format('Y-m-d H:i:s.u')) {
                return null;
            }

            return $target->token.':'.now()->toDateString();
        }
        if ($code === 'job_due') {
            if (! $target->published || ! in_array($target->status, ['approved', 'released', 'accepted', 'in_progress', 'partially_received'], true)) {
                return null;
            }
        } elseif ($code === 'invoice_due') {
            if ($target->status !== 'approved') {
                return null;
            }
            $s = $this->q($rule->tenant_id, 'managed_payment_schedules')->where('invoice_id', $target->id)->where('status', 'active')->limit(2)->get();
            if ($s->count() !== 1) {
                return null;
            }
            $target->due = $s->first()->due_on;
            $w = (object) ['tenant_id' => $rule->tenant_id];
            $balance = app(BillingService::class)->balances($w, $target->invoice);
            if (Money::cmp($balance['outstanding'],'0.00') <= 0) {
                return null;
            }
        } else {
            return null;
        }
        if (! $target->due || $target->due > now()->addDays((int) $rule->threshold)->toDateString()) {
            return null;
        }

        return $target->token.':'.$target->due.':'.now()->toDateString();
    }
}
