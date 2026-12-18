<?php

namespace App\Http\Controllers\Web;

use App\Modules\Gst\Domain\Tax;
use App\Modules\Jobs\Application\JobService;
use App\Modules\Tenancy\Application\Services\SessionRegistry;
use App\Modules\Tenancy\Application\Services\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class GstController
{
    public function __construct(private WorkspaceAccess $access, private SessionRegistry $sessions) {}

    private function w(Request $r, string $p): object
    {
        abort_unless(config('gst.enabled'), 404);
        $w = $r->attributes->get('manufacturerWorkspace') ?? abort(404);
        abort_unless(JobService::can($r->attributes->get('manufacturerGrants'), 'gst-01.'.$p), 403);

        return $w;
    }

    private function records(object $w)
    {
        return DB::table('managed_gst_records')->where('tenant_id', $w->tenant_id)->whereIn('site_id', $this->access->sites($w)->pluck('id'));
    }

    private function page(object $w, string $v, array $d = [])
    {
        $g = $this->access->permissions($w->tenant_id, $w->membership_id);

        return response()->view('gst.'.$v, $d + ['workspace' => $w, 'grants' => $g, 'can' => fn ($p) => JobService::can($g, 'gst-01.'.$p)])->header('Cache-Control', 'private, no-store');
    }

    private function fresh(Request $r, object $w): void
    {
        abort_unless($this->sessions->valid($r) && $r->session()->get('mfa_passed') && time() - (int) $r->session()->get('mfa_verified_at', 0) <= 900, 403, 'Complete MFA again.');
    }

    public function index(Request $r)
    {
        $w = $this->w($r, 'view');

        return $this->page($w, 'index', ['items' => $this->records($w)->orderByDesc('id')->paginate(30), 'sites' => $this->access->sites($w)]);
    }

    public function create(Request $r)
    {
        $w = $this->w($r, 'prepare');
        $i = $r->validate(['site_id' => 'required|integer', 'kind' => 'required|in:registration,classification,rate,deadline,external_reference', 'reference' => 'required|string|max:120', 'effective_on' => 'required|date_format:Y-m-d', 'detail' => 'required|string|max:500', 'rate' => 'nullable|numeric|between:0,100']);
        $this->fresh($r, $w);
        abort_unless($this->access->sites($w)->contains(fn ($s) => (string) $s->id === (string) $i['site_id']), 404);
        if ($i['kind'] === 'registration') {
            abort_unless(preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][A-Z0-9]Z[A-Z0-9]$/D', $i['reference']), 422, 'GSTIN format invalid.');
        }$id = DB::table('managed_gst_records')->insertGetId(['tenant_id' => $w->tenant_id, 'site_id' => $i['site_id'], 'created_by' => $w->membership_id, 'kind' => $i['kind'], 'reference' => $i['reference'], 'payload' => json_encode(['detail' => $i['detail'], 'rate' => $i['rate'] ?? null]), 'effective_on' => $i['effective_on'], 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('status', 'GST record prepared for review.');
    }

    public function review(Request $r, string $id)
    {
        $w = $this->w($r, 'review');
        $this->fresh($r, $w);
        $i = $r->validate(['decision' => 'required|in:approved,rejected', 'reason' => 'required|string|max:500']);
        $d = $this->records($w)->where('id', $id)->first() ?? abort(404);
        abort_unless($d->status === 'pending' && (string) $d->created_by !== (string) $w->membership_id, 409, 'Independent review required.');
        $this->records($w)->where('id', $id)->update(['status' => $i['decision'], 'reviewed_by' => $w->membership_id, 'review_reason' => $i['reason'], 'updated_at' => now()]);

        return back()->with('status', 'GST review recorded.');
    }

    public function calculate(Request $r)
    {
        $w = $this->w($r, 'view');
        $i = $r->validate(['amount' => 'required|string', 'rate_id' => 'required|integer', 'supply' => 'required|in:intra,inter']);
        $d = $this->records($w)->where('id', $i['rate_id'])->where('kind', 'rate')->where('status', 'approved')->first() ?? abort(404);
        $p = json_decode($d->payload, true);

        return $this->page($w, 'calculation', ['d' => $d, 'result' => Tax::calculate($i['amount'], (string) $p['rate'], $i['supply'] === 'inter')]);
    }

    public function reports(Request $r)
    {
        $w = $this->w($r, 'reports');
        $i = $r->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from']);
        $from = $i['from'] ?? now()->startOfMonth()->toDateString();
        $to = $i['to'] ?? now()->toDateString();
        $records = $this->records($w)->whereBetween('effective_on', [$from, $to])->orderBy('effective_on')->paginate(50)->withQueryString();

        return $this->page($w,'reports',compact('records','from','to'));
    }
}
