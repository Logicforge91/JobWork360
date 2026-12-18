<?php

namespace App\Http\Controllers\Web;

use App\Modules\Jobs\Application\JobService;
use App\Modules\Tenancy\Application\Services\SessionRegistry;
use App\Modules\Tenancy\Application\Services\WorkspaceAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class ComplianceController
{
    public function __construct(
        private WorkspaceAccess $access,
        private SessionRegistry $sessions,
    ) {}

    private function scope(Request $request, string|array $permissions): object
    {
        abort_unless(config('documents.enabled'), 404);

        $workspace = $request->attributes->get('manufacturerWorkspace') ?? abort(404);
        $grants = $this->access->permissions($workspace->tenant_id, $workspace->membership_id);
        $allowed = collect((array) $permissions)->contains(
            fn (string $permission): bool => JobService::can($grants, 'doc-01.'.$permission),
        );

        abort_unless($allowed, 403);

        return $workspace;
    }

    private function q(object $workspace, string $table): Builder
    {
        return DB::table($table)->where($table.'.tenant_id', $workspace->tenant_id);
    }

    private function docs(object $workspace): Builder
    {
        return $this->q($workspace, 'managed_compliance_documents')
            ->whereIn(
                'managed_compliance_documents.site_id',
                $this->access->sites($workspace)->pluck('id'),
            );
    }

    private function documentQuery(object $workspace): Builder
    {
        return $this->docs($workspace)
            ->leftJoin('sites as compliance_sites', function ($join) use ($workspace): void {
                $join->on('compliance_sites.id', '=', 'managed_compliance_documents.site_id')
                    ->where('compliance_sites.tenant_id', $workspace->tenant_id);
            })
            ->leftJoin('vendors as compliance_vendors', function ($join) use ($workspace): void {
                $join->on('compliance_vendors.id', '=', 'managed_compliance_documents.vendor_id')
                    ->where('compliance_vendors.tenant_id', $workspace->tenant_id);
            })
            ->select(
                'managed_compliance_documents.*',
                'compliance_sites.name as site_name',
                'compliance_vendors.display_name as vendor_name',
            );
    }

    private function doc(object $workspace, int|string $id, bool $lock = false): object
    {
        $query = $this->documentQuery($workspace)
            ->where('managed_compliance_documents.id', $id);

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first() ?? abort(404);
    }

    private function version(object $workspace, object $document, int|string $version, bool $lock = false): object
    {
        $query = $this->q($workspace, 'managed_compliance_versions')
            ->where('managed_compliance_versions.document_id', $document->id)
            ->where('managed_compliance_versions.id', $version);

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first() ?? abort(404);
    }

    private function fresh(Request $request, object $workspace, string $permission): void
    {
        abort_unless(
            DB::table('tenants')
                ->where('id', $workspace->tenant_id)
                ->lockForUpdate()
                ->first()?->status === 'active',
            404,
        );

        $verifiedAt = (int) $request->session()->get('mfa_verified_at', 0);
        $now = time();
        abort_unless(
            $this->sessions->valid($request)
                && $request->session()->get('mfa_passed')
                && $verifiedAt > 0
                && $verifiedAt <= $now
                && $now - $verifiedAt <= 900,
            403,
        );

        $freshWorkspace = $this->access->resolve($request->user()->id, $workspace->slug);
        abort_unless(
            (string) $freshWorkspace->membership_id === (string) $workspace->membership_id
                && JobService::can(
                    $this->access->permissions($workspace->tenant_id, $workspace->membership_id),
                    'doc-01.'.$permission,
                ),
            403,
        );
    }

    private function auditEvent(Request $request, object $workspace, object $document, string $action, ?string $reason = null): void
    {
        DB::table('audit_events')->insert([
            'tenant_id' => $workspace->tenant_id,
            'site_id' => $document->site_id,
            'membership_id' => $workspace->membership_id,
            'actor_user_id' => $request->user()->id,
            'action_code' => 'compliance.'.$action,
            'resource_type' => 'compliance_document',
            'resource_id' => $document->id,
            'reason' => $reason,
            'correlation_id' => (string) Str::uuid(),
            'occurred_at' => now(),
        ]);
    }

    private function page(Request $request, object $workspace, string $view, array $data = []): Response
    {
        $grants = $this->access->permissions($workspace->tenant_id, $workspace->membership_id);

        return response()
            ->view('compliance.'.$view, $data + [
                'workspace' => $workspace,
                'grants' => $grants,
                'can' => fn (string $permission): bool => JobService::can($grants, 'doc-01.'.$permission),
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    private function storage(): FilesystemAdapter
    {
        return Storage::disk((string) config('documents.disk', 'compliance'));
    }

    private function validatePdf(Request $request): array
    {
        $maxKb = max(1, (int) config('documents.max_kb', 5120));
        $input = $request->validate([
            'file' => ['required', 'file', 'mimetypes:application/pdf', 'max:'.$maxKb],
            'expires_on' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $file = $request->file('file');
        $path = $file?->getRealPath();

        abort_unless(is_string($path) && is_file($path), 422, 'The uploaded PDF could not be read.');

        $bytes = $file->getSize();
        abort_unless(is_int($bytes) && $bytes > 0 && $bytes <= $maxKb * 1024, 422, 'The PDF exceeds the configured size limit.');

        $handle = fopen($path, 'rb');
        abort_unless(is_resource($handle), 422, 'The uploaded PDF could not be read.');
        try {
            $header = fread($handle, 5);
        } finally {
            fclose($handle);
        }
        abort_unless($header === '%PDF-', 422, 'The uploaded file is not a valid PDF.');

        $tailHandle = fopen($path, 'rb');
        abort_unless(is_resource($tailHandle), 422, 'The uploaded PDF could not be read.');
        try {
            fseek($tailHandle, max(0, $bytes - 1024));
            $tail = fread($tailHandle, 1024);
        } finally {
            fclose($tailHandle);
        }
        abort_unless(is_string($tail) && str_contains($tail, '%EOF'), 422, 'The uploaded file is not a complete PDF.');

        $sha256 = hash_file('sha256', $path);
        abort_unless(is_string($sha256), 422, 'The uploaded PDF could not be verified.');

        return [$input, $file, $bytes, $sha256];
    }

    private function verifiedStream(object $version): mixed
    {
        abort_unless(preg_match('/^[a-f0-9]{64}$/D', (string) $version->storage_key) === 1, 404);

        $stream = $this->storage()->readStream($version->storage_key);
        abort_unless(is_resource($stream), 404);

        $hash = hash_init('sha256');
        $bytes = 0;
        try {
            while (! feof($stream)) {
                $chunk = fread($stream, 8192);
                abort_unless(is_string($chunk), 409, 'The stored document could not be read.');
                if ($chunk === '') {
                    break;
                }
                $bytes += strlen($chunk);
                hash_update($hash, $chunk);
            }
        } finally {
            fclose($stream);
        }

        abort_unless(
            $bytes === (int) $version->bytes
                && hash_equals((string) $version->sha256, hash_final($hash)),
            409,
            'The stored document failed integrity verification.',
        );

        $stream = $this->storage()->readStream($version->storage_key);
        abort_unless(is_resource($stream), 404);

        return $stream;
    }

    public function index(Request $request): Response
    {
        $workspace = $this->scope($request, 'view');
        $filters = $request->validate(['expiry' => 'nullable|in:expired,soon']);
        $query = $this->documentQuery($workspace);

        if (! empty($filters['expiry'])) {
            $query->whereExists(function ($query) use ($workspace, $filters): void {
                $query->selectRaw('1')
                    ->from('managed_compliance_versions as v')
                    ->whereColumn('v.document_id', 'managed_compliance_documents.id')
                    ->where('v.tenant_id', $workspace->tenant_id)
                    ->where('v.status', 'approved')
                    ->whereNotNull('v.expires_on')
                    ->where('v.expires_on', '<=', $filters['expiry'] === 'expired'
                        ? now()->toDateString()
                        : now()->addDays(30)->toDateString());

                if ($filters['expiry'] === 'soon') {
                    $query->where('v.expires_on', '>', now()->toDateString());
                }
            });
        }

        return $this->page($request, $workspace, 'index', [
            'items' => $query
                ->orderByDesc('managed_compliance_documents.id')
                ->paginate(25)
                ->withQueryString(),
            'sites' => $this->access->sites($workspace),
            'vendors' => $this->q($workspace, 'vendors')
                ->where('status', 'active')
                ->orderBy('display_name')
                ->limit(500)
                ->get(),
            'filters' => $filters,
        ]);
    }

    public function show(Request $request): Response
    {
        $workspace = $this->scope($request, 'view');
        $document = $this->doc($workspace, $request->route('id'));

        return $this->page($request, $workspace, 'show', [
            'd' => $document,
            'versions' => $this->q($workspace, 'managed_compliance_versions')
                ->leftJoin('tenant_memberships as compliance_creators', function ($join) use ($workspace): void {
                    $join->on('compliance_creators.id', '=', 'managed_compliance_versions.created_by')
                        ->where('compliance_creators.tenant_id', $workspace->tenant_id);
                })
                ->leftJoin('users as compliance_creator_users', 'compliance_creator_users.id', '=', 'compliance_creators.user_id')
                ->select(
                    'managed_compliance_versions.*',
                    'compliance_creator_users.id as creator_user_id',
                    'compliance_creator_users.name as creator_name',
                )
                ->where('managed_compliance_versions.document_id', $document->id)
                ->orderByDesc('version')
                ->paginate(25)
                ->withQueryString(),
            'downloadEnabled' => (bool) config('documents.downloads'),
        ]);
    }

    public function create(Request $request): RedirectResponse
    {
        $workspace = $this->scope($request, 'upload');
        $input = $request->validate([
            'site_id' => ['required', JobService::ID],
            'vendor_id' => ['required', JobService::ID],
            'title' => ['required', 'string', 'max:160'],
            'category' => ['required', 'in:certificate,agreement,challan,other'],
        ]);

        $id = DB::transaction(function () use ($request, $workspace, $input): int {
            $this->fresh($request, $workspace, 'upload');
            abort_unless(
                $this->access->sites($workspace)->contains(
                    fn ($site): bool => (string) $site->id === (string) $input['site_id'],
                ),
                404,
            );
            abort_unless(
                $this->q($workspace, 'vendors')
                    ->where('id', $input['vendor_id'])
                    ->where('status', 'active')
                    ->exists(),
                404,
            );

            $id = DB::table('managed_compliance_documents')->insertGetId($input + [
                'tenant_id' => $workspace->tenant_id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->auditEvent($request, $workspace, $this->doc($workspace, $id), 'create');

            return $id;
        });

        return redirect()->route('compliance.show', [$workspace->slug, $id]);
    }

    public function upload(Request $request): RedirectResponse
    {
        $workspace = $this->scope($request, 'upload');
        [$input, $file, $bytes, $sha256] = $this->validatePdf($request);
        $storageKey = bin2hex(random_bytes(32));

        try {
            DB::transaction(function () use ($request, $workspace, $input, $file, $bytes, $sha256, $storageKey): void {
                $this->fresh($request, $workspace, 'upload');
                $document = $this->doc($workspace, $request->route('id'), true);
                abort_if(
                    $this->q($workspace, 'managed_compliance_versions')
                        ->where('document_id', $document->id)
                        ->where('status', 'pending')
                        ->exists(),
                    409,
                    'Review the pending version before uploading another version.',
                );

                // Locking the parent document serializes version allocation for this document.
                $version = (int) $this->q($workspace, 'managed_compliance_versions')
                    ->where('document_id', $document->id)
                    ->max('version') + 1;

                $path = $file->getRealPath();
                $stream = is_string($path) ? fopen($path, 'rb') : false;
                abort_unless(is_resource($stream), 422, 'The uploaded PDF could not be read.');
                try {
                    $stored = $this->storage()->put($storageKey, $stream, ['visibility' => 'private']);
                } finally {
                    fclose($stream);
                }
                abort_unless($stored, 500, 'The document could not be stored.');

                DB::table('managed_compliance_versions')->insert([
                    'tenant_id' => $workspace->tenant_id,
                    'document_id' => $document->id,
                    'version' => $version,
                    'created_by' => $workspace->membership_id,
                    'storage_key' => $storageKey,
                    'sha256' => $sha256,
                    'bytes' => $bytes,
                    'expires_on' => $input['expires_on'] ?? null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $this->auditEvent($request, $workspace, $document, 'upload', 'Version '.$version);
            });
        } catch (Throwable $exception) {
            try {
                $this->storage()->delete($storageKey);
            } catch (Throwable) {
                // Preserve the original transaction/storage exception for the caller.
            }

            throw $exception;
        }

        return back()->with('status', 'Version uploaded; pending review.');
    }

    public function review(Request $request): RedirectResponse
    {
        $workspace = $this->scope($request, 'review');
        $input = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'reason' => ['required', 'string', 'max:500'],
            'confirm' => ['accepted'],
        ]);

        DB::transaction(function () use ($request, $workspace, $input): void {
            $this->fresh($request, $workspace, 'review');
            $document = $this->doc($workspace, $request->route('id'), true);
            $version = $this->version($workspace, $document, $request->route('version'), true);
            $creatorUserId = DB::table('tenant_memberships')
                ->where('tenant_id', $workspace->tenant_id)
                ->where('id', $version->created_by)
                ->value('user_id');

            abort_unless(
                $creatorUserId !== null
                    && $version->status === 'pending'
                    && (string) $creatorUserId !== (string) $request->user()->id,
                409,
                'An independent reviewer must review this pending version.',
            );

            $changed = $this->q($workspace, 'managed_compliance_versions')
                ->where('id', $version->id)
                ->where('document_id', $document->id)
                ->where('status', 'pending')
                ->update([
                    'status' => $input['decision'],
                    'reviewed_by' => $workspace->membership_id,
                    'review_reason' => $input['reason'],
                    'updated_at' => now(),
                ]);
            abort_unless($changed === 1, 409, 'This version was already reviewed.');

            if ($input['decision'] === 'approved') {
                $this->q($workspace, 'managed_compliance_versions')
                    ->where('document_id', $document->id)
                    ->where('status', 'approved')
                    ->update(['status' => 'superseded', 'updated_at' => now()]);
            }

            $this->auditEvent(
                $request,
                $workspace,
                $document,
                'review',
                'Version '.$version->version.': '.$input['decision'].' — '.$input['reason'],
            );
        });

        return back()->with('status', 'Review recorded.');
    }

    public function download(Request $request): StreamedResponse
    {
        $workspace = $this->scope($request, ['download', 'review']);
        abort_unless(config('documents.downloads'), 404);

        $document = $this->doc($workspace, $request->route('id'));
        $version = $this->version($workspace, $document, $request->route('version'));
        $grants = $this->access->permissions($workspace->tenant_id, $workspace->membership_id);
        $canDownload = JobService::can($grants, 'doc-01.download');
        $canReview = JobService::can($grants, 'doc-01.review');
        $allowed = in_array($version->status, ['approved', 'superseded'], true)
            ? $canDownload
            : $version->status === 'pending' && $canReview;

        abort_unless($allowed, 404);

        $stream = $this->verifiedStream($version);
        $this->auditEvent($request, $workspace, $document, 'download', 'Version '.$version->version);

        return response()->streamDownload(
            function () use ($stream): void {
                try {
                    fpassthru($stream);
                } finally {
                    fclose($stream);
                }
            },
            'document-'.$document->id.'-v'.$version->version.'.pdf',
            [
                'Content-Type' => 'application/pdf',
                'Content-Length' => (string) $version->bytes,
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
        );
    }

    public function audit(Request $request): Response
    {
        $workspace = $this->scope($request, 'audit');
        $items = DB::table('audit_events as a')
            ->leftJoin('managed_compliance_documents as d', function ($join) use ($workspace): void {
                $join->on('d.id', '=', 'a.resource_id')
                    ->where('d.tenant_id', $workspace->tenant_id);
            })
            ->where('a.tenant_id', $workspace->tenant_id)
            ->where('a.resource_type', 'compliance_document')
            ->whereIn('a.site_id', $this->access->sites($workspace)->pluck('id'))
            ->select('a.*', 'd.title as document_title')
            ->orderByDesc('a.id')
            ->paginate(50)
            ->withQueryString();

        return $this->page($request, $workspace, 'audit', compact('items'));
    }
}
