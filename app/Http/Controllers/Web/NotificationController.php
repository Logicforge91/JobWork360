<?php

namespace App\Http\Controllers\Web;

use App\Modules\Jobs\Application\JobService;
use App\Modules\Notifications\Application\NotificationAccess;
use App\Modules\Notifications\Application\NotificationCatalog;
use App\Modules\Notifications\Application\NotificationWorkflow;
use App\Modules\Notifications\Infrastructure\NotificationRepository as Repo;
use App\Modules\Tenancy\Application\Services\WorkspaceAccess;
use Illuminate\Http\Request;

final class NotificationController
{
    public function __construct(private Repo $repo, private NotificationAccess $access, private NotificationWorkflow $workflow) {}

    private function vendor(Request $r): bool
    {
        return $r->routeIs('vendor.notify.*');
    }

    private function w(Request $r, ?string $permission = null): object
    {
        return $this->access->request($r, $this->vendor($r), $permission);
    }

    private function id(Request $r): string
    {
        return (string) $r->route('id');
    }

    private function page(Request $r, object $w, string $view, array $data = [])
    {
        $vendor = $this->vendor($r);
        $grants = $r->attributes->get('manufacturerGrants') ?? collect();
        $can = fn ($p) => ! $vendor && JobService::can($grants, $p);
        $scope = $vendor ? [$w->slug, $w->vendor_id] : [$w->slug];

        return response()->view('notifications.'.$view, $data + ['workspace' => $w, 'grants' => $grants, 'can' => $can, 'vendor' => $vendor, 'scope' => $scope, 'prefix' => $vendor ? 'vendor.notify.' : 'notify.'])->header('Cache-Control', 'no-store, private');
    }

    public function inbox(Request $r)
    {
        $w = $this->w($r, 'rpt-02.listMyNotifications');
        $vendor = $this->vendor($r);
        $f = $r->validate(['before' => ['nullable', JobService::ID], 'unread' => 'nullable|in:1']);
        $q = $this->repo->messages($w->tenant_id)->where('d.recipient_id', $w->membership_id)->where('d.channel', 'in_app')->where('d.status', 'delivered');
        $vendor ? $q->where('m.vendor_membership_id', $w->vendor_membership_id) : $q->whereNull('m.vendor_membership_id');
        if (! empty($f['before'])) {
            $q->where('d.id', '<', $f['before']);
        }if (! empty($f['unread'])) {
            $q->whereNull('m.read_at');
        }
        // Filter current permissions before rendering; no unfiltered paginator totals or unscoped body data.
        $limit = (int) config('notifications.inbox_scan');
        $raw = $q->orderByDesc('d.id')->limit($limit)->get();
        $items = $raw->filter(fn ($m) => $this->access->own($w, $m, $vendor))->values();
        // A full scan can still contain no rows when the configured limit is zero.
        // Never dereference `last()` until the collection is confirmed non-empty.
        $before = $raw->isNotEmpty() && $raw->count() === $limit ? (string) $raw->last()->id : null;
        $unread = ! empty($f['unread']);
        $email = $this->repo->preference($w->tenant_id, $w->membership_id);

        return $this->page($r, $w, 'inbox', compact('items', 'before', 'unread', 'email'));
    }

    public function poll(Request $r)
    {
        $w = $this->w($r, 'rpt-02.listMyNotifications');
        $q = $this->repo->q($w->tenant_id, 'managed_notification_messages as m')
            ->join('notification_deliveries as d', fn ($j) => $j->on('d.tenant_id', '=', 'm.tenant_id')->on('d.id', '=', 'm.delivery_id'))
            ->where('d.recipient_id', $w->membership_id)->where('d.channel', 'in_app')->where('d.status', 'delivered')->whereNull('m.read_at');
        if ($this->vendor($r)) $q->where('m.vendor_membership_id', $w->vendor_membership_id); else $q->whereNull('m.vendor_membership_id');
        return response()->json(['unread' => $q->count()], 200, ['Cache-Control' => 'no-store, private']);
    }

    public function read(Request $r)
    {
        $w = $this->w($r, 'rpt-02.listMyNotifications');
        $this->workflow->markRead($r, $w, $this->id($r), $this->vendor($r));

        return back()->with('status', 'Notification marked as read.');
    }

    public function preference(Request $r)
    {
        $w = $this->w($r, 'rpt-02.listMyNotifications');
        $i = $r->validate(['email_opt_in' => 'required|boolean']);
        $this->workflow->preference($r, $w, $this->vendor($r), $i);

        return back()->with('status', 'Email preference saved.');
    }

    public function templates(Request $r)
    {
        $w = $this->w($r, 'rpt-06.manageTemplates');
        $items = $this->repo->q($w->tenant_id, 'managed_notification_templates')->orderByDesc('id')->paginate(25);

        return $this->page($r, $w, 'templates', compact('items'));
    }

    public function createTemplate(Request $r)
    {
        $w = $this->w($r, 'rpt-06.manageTemplates');
        $i = $r->validate(['name' => 'required|string|max:120', 'subject' => 'required|string|max:120', 'body' => 'required|string|max:1000']);
        $this->workflow->template($r, $w, $i);

        return redirect()->route('notify.templates', $w->slug)->with('status', 'Template created.');
    }

    public function rules(Request $r)
    {
        $w = $this->w($r, 'rpt-02.listReminders');
        $sites = $this->access->sites($w);
        $siteRows = app(WorkspaceAccess::class)->sites($w);
        $items = $this->repo->rules($w->tenant_id)->whereIn('m.site_id', $sites)->orderByDesc('m.id')->paginate(25);
        $templates = $this->repo->q($w->tenant_id, 'managed_notification_templates')->orderBy('name')->get(['id', 'name']);
        $roles = $this->repo->q($w->tenant_id, 'roles')->where('status', 'active')->orderBy('name')->limit(200)->get(['id', 'name']);
        $triggers = array_filter(NotificationCatalog::TRIGGERS, fn ($k) => NotificationCatalog::available($k), ARRAY_FILTER_USE_KEY);

        return $this->page($r, $w, 'rules', compact('items', 'siteRows', 'templates', 'roles', 'triggers'));
    }

    public function createRule(Request $r)
    {
        $w = $this->w($r, 'rpt-02.createReminder');
        $i = $r->validate(['site_id' => ['required', JobService::ID], 'template_id' => ['required', JobService::ID], 'role_id' => ['nullable', JobService::ID],
            'trigger' => 'required|in:'.implode(',', array_keys(NotificationCatalog::TRIGGERS)), 'threshold' => 'required|integer|min:0|max:168', 'audience' => 'required|in:role,vendor', 'channel' => 'required|in:in_app,email']);
        $this->workflow->createRule($r, $w, $i);

        return redirect()->route('notify.rules', $w->slug)->with('status', 'Paused rule created. Review and activate when ready.');
    }

    public function toggle(Request $r)
    {
        $w = $this->w($r, 'rpt-02.updateReminder');
        $i = $r->validate(['state' => 'required|in:active,paused', 'version' => 'required|integer|min:1|max:4294967295', 'reason' => 'required|string|max:500', 'confirm' => 'accepted']);
        $this->workflow->toggle($r, $w, $this->id($r), $i);

        return redirect()->route('notify.rules', $w->slug)->with('status', 'Rule updated.');
    }

    public function deliveries(Request $r)
    {
        $w = $this->w($r, 'rpt-02.listNotificationDeliveries');
        $sites = app(WorkspaceAccess::class)->sites($w);
        $f = $r->validate(['site_id' => ['nullable', JobService::ID], 'status' => 'nullable|in:queued,delivered,sending,uncertain,suppressed']);
        $items = null;
        if (! empty($f['site_id'])) {
            $this->access->site($w, $f['site_id']);
            $q = $this->repo->messages($w->tenant_id)->where('m.site_id', $f['site_id']);
            if (! empty($f['status'])) {
                $q->where('d.status', $f['status']);
            }
            // Administrative history includes delivery metadata, never rendered text, recipient address or target IDs.
            $items = $q->select('d.id', 'd.channel', 'd.status', 'd.attempts', 'd.created_at', 'd.delivered_at', 'd.last_error')->orderByDesc('d.id')->paginate(25)->withQueryString();
        }

        return $this->page($r, $w, 'deliveries', compact('sites', 'f', 'items'));
    }

    public function retry(Request $r)
    {
        $w = $this->w($r,'rpt-02.retryNotification');
        $i = $r->validate(['reason' => 'required|string|max:500', 'attempts' => 'required|integer|min:1|max:3', 'confirm' => 'accepted']);
        $this->workflow->retry($r,$w,$this->id($r),$i);

        return back()->with('status','Delivery queued for reauthorization.');
    }
}
