<?php

namespace App\Modules\Inventory\Application;

use App\Modules\Inventory\Domain\Quantity as Q;
use App\Modules\Inventory\Infrastructure\InventoryRepository as Repo;
use App\Modules\Tenancy\Application\Services\SessionRegistry;
use App\Modules\Tenancy\Application\Services\TeamCatalogue;
use App\Modules\Tenancy\Application\Services\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class InventoryService
{
    public const OWNER = TeamCatalogue::OWNER;

    public const CSV = ['sku', 'description', 'base_uom_id', 'precision_digits', 'batch_required', 'category', 'reorder_level'];

    public function __construct(private Repo $repo, private WorkspaceAccess $access, private SessionRegistry $sessions) {}

    public static function allowed($g, string $p): bool
    {
        return $g->contains(self::OWNER) || $g->contains($p);
    }

    public function authorize(Request $r, string $p): object
    {
        abort_unless(config('inventory.enabled'), 404);
        abort_unless(self::allowed($r->attributes->get('manufacturerGrants'), $p), 403);

        return $r->attributes->get('manufacturerWorkspace');
    }

    private function q(object $w, string $t)
    {
        return $this->repo->q($w, $t);
    }

    private function active(object $w, string $t, $id): object
    {
        return $this->q($w, $t)->where('id', $id)->where('status', 'active')->first() ?? abort(404);
    }

    private function lock(Request $r, object $w, string $p): void
    {
        abort_unless(DB::table('tenants')->where('id', $w->tenant_id)->lockForUpdate()->first()?->status === 'active', 404);
        abort_unless($this->sessions->valid($r) && $r->session()->get('mfa_passed') && time() - (int) $r->session()->get('mfa_verified_at', 0) <= config('inventory.write_mfa_minutes') * 60, 403, 'Sign in and complete MFA again.');
        $fresh = $this->access->resolve($r->user()->id, $w->slug);
        abort_unless((string) $fresh->membership_id === (string) $w->membership_id && self::allowed($this->access->permissions($w->tenant_id, $w->membership_id), $p), 403);
    }

    private function audit(Request $r, object $w, string $op, string $type, $id, ?string $reason = null, $site = null): void
    {
        DB::table('audit_events')->insert(['tenant_id' => $w->tenant_id, 'actor_user_id' => $r->user()->id, 'membership_id' => $w->membership_id, 'site_id' => $site, 'action_code' => 'inventory.'.$op, 'resource_type' => $type, 'resource_id' => $id, 'reason' => $reason, 'correlation_id' => (string) Str::uuid(), 'occurred_at' => now()]);
    }

    private function write(Request $r, object $w, string $p, string $op, array $i, \Closure $fn): string
    {
        return DB::transaction(function () use ($r, $w, $p, $op, $i, $fn) {
            $this->lock($r, $w, $p);
            $key = $r->validate(['request_key' => 'required|uuid'])['request_key'];
            $hash = hash('sha256', json_encode($i, JSON_THROW_ON_ERROR));
            $query = $this->q($w, 'idempotency_requests')->where('membership_id', $w->membership_id)->where('operation', $op)->where('request_key', $key);
            if ($old = $query->lockForUpdate()->first()) {
                abort_unless($old->status === 'completed' && hash_equals($old->payload_hash, $hash), 409, 'Request key reused.');

                return (string) $old->result_id;
            }$id = $fn();
            DB::table('idempotency_requests')->insert(['tenant_id' => $w->tenant_id, 'membership_id' => $w->membership_id, 'operation' => $op, 'request_key' => $key, 'payload_hash' => $hash, 'status' => 'completed', 'result_type' => 'inventory_master', 'result_id' => $id, 'expires_at' => now()->addDays(7)]);

            return (string) $id;
        }, 3);
    }

    public static function itemRules(bool $create): array
    {
        return ['sku' => $create ? 'required|string|max:120' : 'prohibited', 'description' => 'required|string|max:255', 'base_uom_id' => $create ? 'required|regex:/^[1-9][0-9]{0,18}$/D' : 'prohibited', 'precision_digits' => $create ? 'required|integer|min:0|max:6' : 'prohibited', 'batch_required' => $create ? 'required|boolean' : 'prohibited', 'category' => 'nullable|string|max:100', 'reorder_level' => ['required', 'regex:'.Q::PATTERN], 'version' => $create ? 'prohibited' : 'required|integer|min:1'];
    }

    private function units(string $v, int $precision = 6): int
    {
        try {
            return Q::units($v, $precision);
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['quantity' => $e->getMessage()]);
        }
    }

    private function insertItem(Request $r, object $w, array $i): int
    {
        $u = $this->active($w, 'uoms', $i['base_uom_id']);
        abort_unless((int) $i['precision_digits'] <= (int) $u->precision_digits, 422, 'Item precision exceeds unit precision.');
        $this->units($i['reorder_level'], (int) $i['precision_digits']);
        $sku = trim($i['sku']);
        abort_if($sku === '' || $this->q($w, 'items')->where('sku', $sku)->exists(), 409, 'Duplicate or empty SKU.');
        $id = DB::table('items')->insertGetId(['tenant_id' => $w->tenant_id, 'sku' => $sku, 'description' => $i['description'], 'base_uom_id' => $u->id, 'precision_digits' => $i['precision_digits'], 'batch_required' => (int) $i['batch_required'], 'category' => $i['category'] ?? null, 'reorder_level' => $i['reorder_level']]);
        $this->audit($r, $w, 'item.created', 'item', $id);

        return $id;
    }

    public function item(Request $r, object $w, array $i, ?string $id = null): string
    {
        return $this->write($r, $w, 'tenant.mas-02.'.($id ? 'updateItem' : 'createItem'), 'inv.item.'.($id ?? 'new'), $i, function () use ($r, $w, $i, $id) {
            if (! $id) {
                return $this->insertItem($r, $w, $i);
            }$old = $this->active($w, 'items', $id);
            abort_unless((string) $old->profile_version === (string) $i['version'], 409, 'Stale material profile.');
            $this->units($i['reorder_level'], (int) $old->precision_digits);
            $this->q($w, 'items')->where('id', $id)->update(['description' => $i['description'], 'category' => $i['category'] ?? null, 'reorder_level' => $i['reorder_level'], 'profile_version' => DB::raw('profile_version+1'), 'updated_at' => now()]);
            $this->audit($r, $w, 'item.updated', 'item', $id);

            return $id;
        });
    }

    public function retire(Request $r, object $w, string $id, array $i): string
    {
        return $this->write($r, $w, 'tenant.mas-02.retireItem', 'inv.retire.'.$id, $i, function () use ($r, $w, $id, $i) {
            $old = $this->active($w, 'items', $id);
            abort_unless((string) $old->profile_version === (string) $i['version'], 409, 'Stale material profile.');
            foreach (['item_batches' => ['item_id'], 'item_uoms' => ['item_id'], 'vendor_rates' => ['item_id'], 'job_lines' => ['item_id'], 'job_revision_lines' => ['output_item_id'], 'conversion_rules' => ['input_item_id', 'output_item_id'], 'qc_templates' => ['item_id']] as $table => $columns) {
                foreach ($columns as $column) {
                    abort_if($this->q($w, $table)->where($column, $id)->exists(), 409, 'Material has references; retirement requires a reviewed lifecycle process.');
                }
            }$this->q($w, 'items')->where('id', $id)->update(['status' => 'inactive', 'profile_version' => DB::raw('profile_version+1'), 'updated_at' => now()]);
            $this->audit($r, $w, 'item.retired', 'item', $id, $i['reason']);

            return $id;
        });
    }

    public function unit(Request $r, object $w, array $i): string
    {
        return $this->write($r, $w, 'tenant.mas-02.createUnit', 'inv.unit', $i, function () use ($r, $w, $i) {
            $i['code'] = strtoupper($i['code']);
            abort_if($this->q($w, 'uoms')->where('code', $i['code'])->exists(), 409, 'Unit code exists.');
            $id = DB::table('uoms')->insertGetId($i + ['tenant_id' => $w->tenant_id]);
            $this->audit($r, $w, 'unit.created', 'uom', $id);

            return $id;
        });
    }

    public function batch(Request $r, object $w, array $i): string
    {
        return $this->write($r, $w, 'tenant.mas-02.createBatch', 'inv.batch', $i, function () use ($r, $w, $i) {
            $item = $this->active($w, 'items', $i['item_id']);
            abort_if($this->q($w, 'item_batches')->where('item_id', $item->id)->where('lot_no', $i['lot_no'])->exists(), 409, 'Lot exists.');
            $id = DB::table('item_batches')->insertGetId($i + ['tenant_id' => $w->tenant_id]);
            $this->audit($r, $w, 'batch.created', 'item_batch', $id);

            return $id;
        });
    }

    public function conversion(Request $r, object $w, array $i): string
    {
        return $this->write($r, $w, 'tenant.mas-02.createItemUnit', 'inv.conversion', $i, function () use ($r, $w, $i) {
            $item = $this->active($w, 'items', $i['item_id']);
            $u = $this->active($w, 'uoms', $i['uom_id']);
            $base = $this->active($w, 'uoms', $item->base_uom_id);
            abort_unless($u->dimension === $base->dimension && (string) $u->id !== (string) $base->id, 422, 'Different unit of the same dimension required.');
            abort_if(! preg_match('/[1-9]/', $i['factor_to_base']), 422, 'Positive factor required.');
            abort_if($this->q($w, 'item_uoms')->where('item_id', $item->id)->where('uom_id', $u->id)->exists(), 409, 'Conversion already registered; version changes deferred.');
            $id = DB::table('item_uoms')->insertGetId($i + ['tenant_id' => $w->tenant_id, 'version' => 1, 'effective_from' => now(), 'status' => 'active']);
            $this->audit($r, $w, 'conversion.created', 'item_uom', $id);

            return $id;
        });
    }

    public function location(Request $r, object $w, array $i): string
    {
        return $this->write($r, $w, self::OWNER, 'inv.location', $i, function () use ($r, $w, $i) {
            $wh = $this->repo->warehouses($w)->where('id', $i['warehouse_id'])->first() ?? abort(404);
            $site = $this->active($w, 'sites', $wh->site_id);
            $this->active($w, 'legal_entities', $site->legal_entity_id);
            $code = strtoupper($i['code']);
            abort_if(str_starts_with($code, 'SYS-') || $this->q($w, 'stock_locations')->where('site_id', $site->id)->where('code', $code)->exists(), 409, 'Reserved or duplicate location code.');
            $id = DB::table('stock_locations')->insertGetId(['tenant_id' => $w->tenant_id, 'legal_entity_id' => $site->legal_entity_id, 'site_id' => $site->id, 'warehouse_id' => $wh->id, 'code' => $code, 'bucket' => 'warehouse_available']);
            $this->audit($r, $w, 'location.created', 'stock_location', $id, null, $site->id);

            return $id;
        });
    }

    private function physical(object $w, $id): object
    {
        $l = $this->repo->physical($w)->where('id', $id)->where('status', 'active')->first() ?? abort(404);
        $wh = $this->repo->warehouses($w)->where('id', $l->warehouse_id)->first() ?? abort(404);
        $site = $this->active($w, 'sites', $l->site_id);
        abort_unless((string) $wh->site_id === (string) $l->site_id && (string) $site->legal_entity_id === (string) $l->legal_entity_id, 409, 'Inconsistent location.');
        $this->active($w, 'legal_entities', $l->legal_entity_id);

        return $l;
    }

    private function virtual(object $w, object $l, string $bucket): object
    {
        $code = 'SYS-'.strtoupper(str_replace('_', '-', $bucket));
        $q = $this->q($w, 'stock_locations')->where('site_id', $l->site_id)->where('code', $code);
        $v = $q->first();
        if (! $v) {
            $id = DB::table('stock_locations')->insertGetId(['tenant_id' => $w->tenant_id, 'site_id' => $l->site_id, 'legal_entity_id' => $l->legal_entity_id, 'code' => $code, 'bucket' => $bucket]);
            $v = $this->q($w, 'stock_locations')->where('id', $id)->first();
        }abort_unless($v->bucket === $bucket && $v->warehouse_id === null && $v->vendor_id === null && $v->status === 'active' && (string) $v->legal_entity_id === (string) $l->legal_entity_id, 409, 'Invalid virtual location.');

        return $v;
    }

    private function change(object $w, object $l, $batch, int $delta): void
    {
        $q = $this->q($w, 'stock_balances')->where('location_id', $l->id)->where('batch_id', $batch);
        $row = $q->lockForUpdate()->first();
        $qty = $this->units((string) ($row->quantity ?? '0'));
        $reserved = $this->units((string) ($row->reserved_qty ?? '0'));
        $next = $qty + $delta;
        abort_unless($next >= $reserved && $next <= Q::MAX, 409, 'Insufficient available stock or balance limit exceeded.');
        if ($row) {
            $q->update(['quantity' => Q::decimal($next), 'row_version' => DB::raw('row_version+1'), 'updated_at' => now()]);
        } else {
            DB::table('stock_balances')->insert(['tenant_id' => $w->tenant_id, 'location_id' => $l->id, 'batch_id' => $batch, 'quantity' => Q::decimal($next)]);
        }
    }

    public function post(Request $r, object $w, array $i): string
    {
        return DB::transaction(function () use ($r, $w, $i) {
            $type = $i['type'];
            $p = $type === 'opening' ? 'tenant.mas-02.postOpeningStock' : self::OWNER;
            $this->lock($r, $w, $p);
            $key = $r->validate(['request_key' => 'required|uuid'])['request_key'];
            $hash = hash('sha256', json_encode($i, JSON_THROW_ON_ERROR));
            $old = $this->q($w, 'inventory_postings')->where('request_key', $key)->lockForUpdate()->first();
            $l = $this->physical($w, $i['location_id']);
            $other = $type === 'transfer' ? $this->physical($w, $i['destination_id']) : null;
            if ($other) {
                abort_unless((string) $l->site_id === (string) $other->site_id && (string) $l->id !== (string) $other->id, 422, 'Use distinct locations at the same site.');
            }
            if ($old) {
                abort_unless((string) $old->membership_id === (string) $w->membership_id && hash_equals($old->payload_hash, $hash) && $old->event_id, 409, 'Posting key reused.');

                return (string) $old->event_id;
            }
            $batch = $this->active($w, 'item_batches', $i['batch_id']);
            $item = $this->active($w, 'items', $batch->item_id);
            $qty = $this->units($i['quantity'], (int) $item->precision_digits);
            abort_unless($qty > 0, 422, 'Positive quantity required.');
            if ($type === 'opening') {
                abort_if($this->q($w, 'stock_movements')->where('batch_id', $batch->id)->where(fn ($q) => $q->where('from_location_id', $l->id)->orWhere('to_location_id', $l->id))->exists() || $this->q($w, 'stock_balances')->where('location_id', $l->id)->where('batch_id', $batch->id)->exists(), 409, 'Opening stock only before any movement or balance for this lot/location.');
            }
            if (in_array($type, ['opening', 'adjust_in'], true)) {
                $from = $this->virtual($w, $l, 'virtual_source');
                $to = $l;
                $this->change($w, $l, $batch->id, $qty);
            } elseif ($type === 'adjust_out') {
                $from = $l;
                $to = $this->virtual($w, $l, 'virtual_sink');
                $this->change($w, $l, $batch->id, -$qty);
            } else {
                $from = $l;
                $to = $other;
                $this->change($w, $l, $batch->id, -$qty);
                $this->change($w, $other, $batch->id, $qty);
            }
            $pid = DB::table('inventory_postings')->insertGetId(['tenant_id' => $w->tenant_id, 'membership_id' => $w->membership_id, 'request_key' => $key, 'payload_hash' => $hash, 'created_at' => now(), 'updated_at' => now()]);
            $eid = DB::table('stock_events')->insertGetId(['tenant_id' => $w->tenant_id, 'event_type' => $type, 'source_type' => 'inventory_posting', 'source_id' => $pid, 'idempotency_key' => 'inventory:'.$key, 'payload_hash' => $hash, 'effective_at' => now(), 'posted_at' => now(), 'posted_by' => $w->membership_id, 'reason' => $i['reason']]);
            DB::table('stock_movements')->insert(['tenant_id' => $w->tenant_id, 'event_id' => $eid, 'line_no' => 1, 'batch_id' => $batch->id, 'from_location_id' => $from->id, 'to_location_id' => $to->id, 'base_quantity' => Q::decimal($qty)]);
            $this->q($w, 'inventory_postings')->where('id', $pid)->update(['event_id' => $eid, 'updated_at' => now()]);
            $this->audit($r, $w, 'stock.'.$type, 'stock_event', $eid, $i['reason'], $l->site_id);

            return (string) $eid;
        }, 3);
    }

    public function import(Request $r, object $w, string $path): string
    {
        $f = fopen($path, 'r');
        abort_unless($f, 422);
        $rows = [];
        try {
            abort_unless(fgetcsv($f, 0, ',', '"', '') === self::CSV, 422, 'Invalid CSV header.');
            while (($row = fgetcsv($f, 0, ',', '"', '')) !== false) {
                abort_unless(count($row) === count(self::CSV) && count($rows) < 200, 422, 'Invalid row or 200-row limit.');
                $i = array_combine(self::CSV, $row);
                $i['category'] = $i['category'] === '' ? null : $i['category'];
                $rows[] = Validator::make($i, self::itemRules(true))->validate();
            }
        } finally {
            fclose($f);
        }abort_unless(count($rows) > 0, 422, 'No records.');

        return $this->write($r, $w, 'tenant.mas-02.createItem', 'inv.import', $rows, function () use ($r, $w, $rows) {
            $id = 0;
            foreach ($rows as $i) {
                $id = $this->insertItem($r, $w, $i);
            }

            return $id;
        });
    }

    public static function safeCsv($v): string
    {
        $v = (string) $v;

        return preg_match('/^[\s\x00-\x1f]*[=+@-]|^[\t\r\n]/u', $v) ? "'".$v : $v;
    }
}
