<?php

namespace App\Http\Controllers\Api;

use App\Modules\Tenancy\Application\Services\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class IntegrationController
{
    public function __construct(private WorkspaceAccess $access) {}

    private function workspace(Request $r, string $slug): object
    {
        abort_unless(config('integrations.enabled'), 404);
        $u = $r->user();
        $token = $u->currentAccessToken();
        abort_unless($token, 401);
        $w = $this->access->list($u->id)->firstWhere('slug', $slug) ?? abort(404);
        DB::table('managed_api_credentials')->where('token_id', $token->id)->where('tenant_id', $w->tenant_id)->where('membership_id', $w->membership_id)->where('auth_version', $u->auth_version)->first() ?? abort(403);

        return $w;
    }

    public function jobs(Request $r, string $tenantSlug)
    {
        $w = $this->workspace($r, $tenantSlug);
        abort_unless(in_array('read', $r->user()->currentAccessToken()->abilities, true) || in_array('*', $r->user()->currentAccessToken()->abilities, true), 403);
        $q = DB::table('job_orders')->where('tenant_id', $w->tenant_id)->whereIn('site_id', $this->access->sites($w)->pluck('id'))->select('id', 'site_id', 'status', 'created_at')->orderByDesc('id');

        return response()->json($q->paginate(min((int) $r->integer('per_page', 25), 100)));
    }

    public function ingest(Request $r, string $tenantSlug)
    {
        $w = $this->workspace($r, $tenantSlug);
        abort_unless(in_array('ingest', $r->user()->currentAccessToken()->abilities, true) || in_array('*', $r->user()->currentAccessToken()->abilities, true), 403);
        $i = $r->validate(['reference' => 'required|string|max:120']);
        $key = $r->header('Idempotency-Key');
        abort_unless(is_string($key) && preg_match('/^[A-Za-z0-9_-]{16,64}$/D', $key), 422);
        $old = DB::table('managed_integration_messages')->where('tenant_id', $w->tenant_id)->where('idempotency_key', $key)->first();
        if ($old) {
            abort_if($old->reference !== $i['reference'], 409, 'Idempotency key conflict.');

            return response()->json(['id' => $old->id, 'reference' => $old->reference, 'received' => true]);
        } $id = DB::table('managed_integration_messages')->insertGetId(['tenant_id' => $w->tenant_id, 'membership_id' => $w->membership_id, 'idempotency_key' => $key, 'reference' => $i['reference'], 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['id' => $id, 'reference' => $i['reference'], 'received' => true],201);
    }
}
