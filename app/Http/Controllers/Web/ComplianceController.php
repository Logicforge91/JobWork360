<?php

namespace App\Http\Controllers\Web;

use App\Modules\Jobs\Application\JobService;
use App\Modules\Tenancy\Application\Services\SessionRegistry;
use App\Modules\Tenancy\Application\Services\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ComplianceController
{
    public function __construct(private WorkspaceAccess $access, private SessionRegistry $sessions) {}

    private function workspace(Request $r, string $permission): object
    {
        abort_unless(config('documents.enabled'), 404);
        $w = $r->attributes->get('manufacturerWorkspace') ?? abort(404);
        abort_unless(JobService::can($r->attributes->get('manufacturerGrants'), 'doc-01.'.$permission), 403);

        return $w;
    }

    private function docs(object $w)
    {
        return DB::table('managed_compliance_documents')->where('tenant_id', $w->tenant_id)->whereIn('site_id', $this->access->sites($w)->pluck('id'));
    }

    private function doc(object $w, int|string $id): object
    {
        return $this->docs($w)->where('id', $id)->first() ?? abort(404);
    }

    private function writeCheck(Request $r, object $w): void
    {
        abort_unless($this->sessions->valid($r) && $r->session()->get('mfa_passed') && time() - (int) $r->session()->get('mfa_verified_at', 0) <= 900, 403, 'Complete MFA again.');
    }

    private function page(Request $r, object $w, string $view, array $data = [])
    {
        $grants = $this->access->permissions($w->tenant_id, $w->membership_id);

        return response()->view('compliance.'.$view, $data + ['workspace' => $w, 'grants' => $grants, 'owner' => $grants->contains('tenant.access.owner'), 'can' => fn ($p) => JobService::can($grants, 'doc-01.'.$p)])->header('Cache-Control', 'private, no-store');
    }

    private function recordAudit(Request $r, object $w, object $d, string $action, ?string $reason = null): void
    {
        DB::table('audit_events')->insert(['tenant_id' => $w->tenant_id, 'site_id' => $d->site_id, 'membership_id' => $w->membership_id, 'actor_user_id' => $r->user()->id, 'action_code' => 'compliance.'.$action, 'resource_type' => 'compliance_document', 'resource_id' => $d->id, 'reason' => $reason, 'correlation_id' => (string) Str::uuid(), 'occurred_at' => now()]);
    }

    public function index(Request $r)
    {
        $w = $this->workspace($r, 'view');

        return $this->page($r, $w, 'index', ['items' => $this->docs($w)->orderByDesc('id')->paginate(25), 'sites' => $this->access->sites($w), 'vendors' => DB::table('vendors')->where('tenant_id', $w->tenant_id)->where('status', 'active')->orderBy('display_name')->get()]);
    }

    public function audit(Request $r)
    {
        $w = $this->workspace($r, 'audit');
        $items = DB::table('audit_events')->where('tenant_id', $w->tenant_id)->where('resource_type', 'compliance_document')->whereIn('site_id', $this->access->sites($w)->pluck('id'))->orderByDesc('id')->paginate(50);

        return $this->page($r, $w, 'audit', compact('items'));
    }

    public function show(Request $r, string $id)
    {
        $w = $this->workspace($r, 'view');
        $d = $this->doc($w, $id);

        return $this->page($r, $w, 'show', ['d' => $d, 'versions' => DB::table('managed_compliance_versions')->where('tenant_id', $w->tenant_id)->where('document_id', $d->id)->orderByDesc('version')->paginate(25)]);
    }

    public function create(Request $r)
    {
        $w = $this->workspace($r, 'upload');
        $i = $r->validate(['site_id' => 'required|integer', 'vendor_id' => 'required|integer', 'title' => 'required|string|max:160', 'category' => 'required|in:certificate,agreement,challan,other']);
        $this->writeCheck($r, $w);
        abort_unless($this->access->sites($w)->contains(fn ($s) => (string) $s->id === (string) $i['site_id']), 404);
        abort_unless(DB::table('vendors')->where('tenant_id', $w->tenant_id)->where('id', $i['vendor_id'])->where('status', 'active')->exists(), 404);
        $id = DB::table('managed_compliance_documents')->insertGetId($i + ['tenant_id' => $w->tenant_id, 'created_at' => now(), 'updated_at' => now()]);
        $this->recordAudit($r, $w, $this->doc($w, $id), 'create');

        return redirect()->route('compliance.show', [$w->slug, $id]);
    }

    public function upload(Request $r, string $id)
    {
        $w = $this->workspace($r, 'upload');
        $this->writeCheck($r, $w);
        $d = $this->doc($w, $id);
        $i = $r->validate(['file' => 'required|file|mimetypes:application/pdf|max:5120', 'expires_on' => 'nullable|date_format:Y-m-d']);
        $bytes = file_get_contents($r->file('file')->getRealPath());
        abort_unless(is_string($bytes) && str_starts_with($bytes, '%PDF-'), 422, 'The uploaded file is not a valid PDF header.');
        $n = (int) DB::table('managed_compliance_versions')->where('tenant_id', $w->tenant_id)->where('document_id', $d->id)->max('version') + 1;
        $key = bin2hex(random_bytes(32));
        $dir = config('documents.root');
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        } file_put_contents($dir.'/'.$key, $bytes, LOCK_EX);
        chmod($dir.'/'.$key, 0600);
        DB::table('managed_compliance_versions')->insert(['tenant_id' => $w->tenant_id, 'document_id' => $d->id, 'version' => $n, 'created_by' => $w->membership_id, 'storage_key' => $key, 'sha256' => hash('sha256', $bytes), 'bytes' => strlen($bytes), 'expires_on' => $i['expires_on'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
        $this->recordAudit($r, $w, $d, 'upload', 'Version '.$n);

        return back()->with('status', 'Version uploaded; pending review.');
    }

    public function review(Request $r, string $id, string $version)
    {
        $w = $this->workspace($r, 'review');
        $this->writeCheck($r, $w);
        $d = $this->doc($w, $id);
        $v = DB::table('managed_compliance_versions')->where('tenant_id', $w->tenant_id)->where('document_id', $d->id)->where('id', $version)->first() ?? abort(404);
        abort_unless($v->status === 'pending' && (string) $v->created_by !== (string) $w->membership_id, 409, 'Independent review required.');
        $i = $r->validate(['decision' => 'required|in:approved,rejected', 'reason' => 'required|string|max:500', 'confirm' => 'accepted']);
        DB::transaction(function () use ($w, $v, $i) {
            if ($i['decision'] === 'approved') {
                DB::table('managed_compliance_versions')->where('tenant_id', $w->tenant_id)->where('document_id', $v->document_id)->where('status', 'approved')->update(['status' => 'superseded', 'updated_at' => now()]);
            } DB::table('managed_compliance_versions')->where('id', $v->id)->update(['status' => $i['decision'], 'reviewed_by' => $w->membership_id, 'review_reason' => $i['reason'], 'updated_at' => now()]);
        });
        $this->recordAudit($r, $w, $d, 'review', 'Version '.$v->version.': '.$i['decision']);

        return back()->with('status', 'Review recorded.');
    }

    public function download(Request $r, string $id, string $version)
    {
        $w = $this->workspace($r, 'download');
        abort_unless(config('documents.downloads'), 404);
        $d = $this->doc($w, $id);
        $v = DB::table('managed_compliance_versions')->where('tenant_id', $w->tenant_id)->where('document_id', $d->id)->where('id', $version)->first() ?? abort(404);
        abort_unless(in_array($v->status, ['approved', 'superseded'], true), 404);
        abort_unless(preg_match('/^[a-f0-9]{64}$/D', $v->storage_key), 404);
        $path = config('documents.root').'/'.$v->storage_key;
        abort_unless(is_file($path) && ! is_link($path), 404);
        $bytes = file_get_contents($path);
        abort_unless(is_string($bytes) && strlen($bytes) === (int) $v->bytes && hash_equals($v->sha256, hash('sha256', $bytes)), 409);
        $this->recordAudit($r, $w, $d, 'download', 'Version '.$v->version);

        return response($bytes, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="document-'.$d->id.'-v'.$v->version.'.pdf"', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }
}
