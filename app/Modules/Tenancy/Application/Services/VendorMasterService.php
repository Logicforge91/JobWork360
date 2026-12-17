<?php

namespace App\Modules\Tenancy\Application\Services;

use App\Modules\Tenancy\Infrastructure\Repositories\VendorMasterRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class VendorMasterService
{
    public function __construct(private VendorMasterRepository $repo, private WorkspaceAccess $access, private SessionRegistry $sessions) {}

    public static function allowed($grants, string $code): bool
    {
        return $grants->contains(TeamCatalogue::OWNER) || $grants->contains($code);
    }

    public function authorize(Request $r, string $code): object
    {
        abort_unless(config('vendormaster.enabled'), 404);
        abort_unless(self::allowed($r->attributes->get('manufacturerGrants'), $code), 403);

        return $r->attributes->get('manufacturerWorkspace');
    }

    private function q(object $w, string $table)
    {
        return $this->repo->query($w, $table);
    }

    private function vendor(object $w, string $id): object
    {
        return $this->q($w, 'vendors')->where('id', $id)->first() ?? abort(404);
    }

    private function active(object $w, string $id): object
    {
        $v = $this->vendor($w, $id);
        abort_unless($v->status === 'active', 409, 'Vendor is not active.');

        return $v;
    }

    private function write(Request $r, object $w, string $permission, string $op, array $input, \Closure $fn): string
    {
        return DB::transaction(function () use ($r, $w, $permission, $op, $input, $fn) {
            abort_unless(DB::table('tenants')->where('id', $w->tenant_id)->lockForUpdate()->first()?->status === 'active', 404);
            abort_unless($this->sessions->valid($r) && $r->session()->get('mfa_passed') && time() - (int) $r->session()->get('mfa_verified_at', 0) <= config('vendormaster.write_mfa_minutes') * 60, 403, 'Sign in and complete MFA again.');
            $fresh = $this->access->resolve($r->user()->id, $w->slug);
            abort_unless((string) $fresh->membership_id === (string) $w->membership_id && self::allowed($this->access->permissions($w->tenant_id, $w->membership_id), $permission), 403);
            $key = $r->validate(['request_key' => 'required|uuid'])['request_key'];
            $hash = hash('sha256', json_encode($input, JSON_THROW_ON_ERROR));
            $q = $this->q($w, 'idempotency_requests')->where('membership_id', $w->membership_id)->where('operation', $op)->where('request_key', $key);
            if ($old = $q->lockForUpdate()->first()) {
                abort_unless($old->status === 'completed' && hash_equals($old->payload_hash, $hash), 409, 'Request key already used.');

                return (string) $old->result_id;
            }
            $id = $fn();
            DB::table('idempotency_requests')->insert(['tenant_id' => $w->tenant_id, 'membership_id' => $w->membership_id, 'operation' => $op, 'request_key' => $key, 'payload_hash' => $hash, 'status' => 'completed', 'result_type' => 'vendor_master', 'result_id' => $id, 'expires_at' => now()->addDays(7)]);

            return (string) $id;
        }, 3);
    }

    private function audit(Request $r, object $w, string $action, string $type, $id, ?string $reason = null): void
    {
        DB::table('audit_events')->insert(['tenant_id' => $w->tenant_id, 'actor_user_id' => $r->user()->id, 'membership_id' => $w->membership_id, 'action_code' => 'vendormaster.'.$action, 'resource_type' => $type, 'resource_id' => $id, 'reason' => $reason, 'correlation_id' => (string) Str::uuid(), 'occurred_at' => now()]);
    }

    public static function profileRules(bool $create): array
    {
        return [
            'code' => $create ? 'required|alpha_dash:ascii|max:32' : 'prohibited', 'legal_name' => 'required|string|max:160', 'display_name' => 'required|string|max:160',
            'gstin' => ['nullable', 'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/D'],
            'line1' => 'nullable|string|max:200', 'line2' => 'nullable|string|max:200', 'city' => 'nullable|string|max:100', 'state' => 'nullable|string|max:100', 'postal_code' => 'nullable|regex:/^[0-9]{6}$/D', 'payment_days' => 'nullable|integer|min:0|max:365',
            'version' => $create ? 'prohibited' : 'required|integer|min:1'];
    }

    private function profile(array $i, ?object $old = null): array
    {
        $address = array_replace((array) json_decode($old?->address_json ?? '{}', true), array_intersect_key($i, array_flip(['line1', 'line2', 'city', 'state', 'postal_code'])));
        $terms = array_replace((array) json_decode($old?->terms_json ?? '{}', true), array_intersect_key($i, ['payment_days' => 1]));

        return ['legal_name' => $i['legal_name'], 'display_name' => $i['display_name'], 'gstin' => $i['gstin'] ?? null, 'address_json' => json_encode($address, JSON_THROW_ON_ERROR), 'terms_json' => json_encode($terms, JSON_THROW_ON_ERROR), 'updated_at' => now()];
    }

    private function insertVendor(Request $r, object $w, array $i): int
    {
        $code = strtoupper($i['code']);
        abort_if($this->q($w, 'vendors')->where('code', $code)->exists(), 409, 'Duplicate vendor code: '.$code);
        $id = DB::table('vendors')->insertGetId($this->profile($i) + ['tenant_id' => $w->tenant_id, 'code' => $code, 'status' => 'active']);
        $this->audit($r, $w, 'created', 'vendor', $id);

        return $id;
    }

    public function save(Request $r, object $w, array $i, ?string $id = null): string
    {
        $p = 'tenant.mas-01.'.($id ? 'updateVendor' : 'createVendor');

        return $this->write($r, $w, $p, 'vm.profile.'.($id ?? 'new'), $i, function () use ($r, $w, $i, $id) {
            if (! $id) {
                return $this->insertVendor($r, $w, $i);
            }
            $old = $this->vendor($w, $id);
            abort_unless((string) $old->profile_version === (string) $i['version'], 409, 'Profile changed; reload.');
            $this->q($w, 'vendors')->where('id', $id)->update($this->profile($i, $old) + ['profile_version' => DB::raw('profile_version+1')]);
            $this->audit($r, $w, 'updated', 'vendor', $id);

            return $id;
        });
    }

    public function status(Request $r, object $w, string $id, array $i): string
    {
        return $this->write($r, $w, 'tenant.mas-01.suspendVendor', 'vm.status.'.$id, $i, function () use ($r, $w, $id, $i) {
            $v = $this->vendor($w, $id);
            abort_unless((string) $v->profile_version === (string) $i['version'] && in_array($v->status, ['active', 'suspended'], true) && $v->status !== $i['status'], 409, 'Invalid or stale transition.');
            $this->q($w, 'vendors')->where('id', $id)->update(['status' => $i['status'], 'profile_version' => DB::raw('profile_version+1'), 'updated_at' => now()]);
            if ($i['status'] === 'suspended') {
                $this->q($w, 'vendor_portal_invitations')->where('vendor_id', $id)->whereNull('accepted_at')->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
            }
            $this->audit($r, $w, 'status.'.$i['status'], 'vendor', $id, $i['reason']);

            return $id;
        });
    }

    public function contact(Request $r, object $w, string $id, array $i, ?string $contact = null): string
    {
        return $this->write($r, $w, 'tenant.mas-01.'.($contact ? 'updateContact' : 'createContact'), 'vm.contact.'.$id.'.'.($contact ?? 'new'), $i, function () use ($r, $w, $id, $i, $contact) {
            $this->active($w, $id);
            $data = ['name' => $i['name'], 'phone' => $i['phone'] ?? null, 'updated_at' => DB::raw('CURRENT_TIMESTAMP(6)')];
            if ($contact) {
                $old = $this->q($w, 'vendor_contacts')->where('vendor_id', $id)->where('id', $contact)->first() ?? abort(404);
                abort_unless($old->status === 'active' && (string) $old->updated_at === $i['expected_updated_at'], 409, 'Contact changed or disabled.');
                $this->q($w, 'vendor_contacts')->where('id', $contact)->update($data);
                $cid = $contact;
            } else {
                $email = strtolower($i['email']);
                abort_if($this->q($w, 'vendor_contacts')->where('vendor_id', $id)->where('email', $email)->exists(), 409, 'Contact email exists.');
                $cid = DB::table('vendor_contacts')->insertGetId($data + ['tenant_id' => $w->tenant_id, 'vendor_id' => $id, 'email' => $email]);
            }
            $this->audit($r, $w, 'contact.saved', 'vendor_contact', $cid);

            return $cid;
        });
    }

    public function process(Request $r, object $w, array $i): string
    {
        return $this->write($r, $w, 'tenant.mas-01.createProcess', 'vm.process', $i, function () use ($r, $w, $i) {
            $code = strtoupper($i['code']);
            abort_if($this->q($w, 'processes')->where('code', $code)->exists(), 409, 'Process exists.');
            $id = DB::table('processes')->insertGetId(['tenant_id' => $w->tenant_id, 'code' => $code, 'name' => $i['name']]);
            $this->audit($r, $w, 'process.created', 'process', $id);

            return $id;
        });
    }

    public function capability(Request $r, object $w, string $id, array $i): string
    {
        return $this->write($r, $w, 'tenant.mas-01.addCapability', 'vm.capability.'.$id, $i, function () use ($r, $w, $id, $i) {
            $this->active($w, $id);
            abort_unless($this->q($w, 'processes')->where('id', $i['process_id'])->where('status', 'active')->exists(), 404);
            $q = $this->q($w, 'vendor_capabilities')->where('vendor_id', $id)->where('process_id', $i['process_id']);
            $old = $q->first();
            $data = ['status' => $i['status'], 'notes' => $i['notes'] ?? null, 'updated_at' => now()];
            if ($old) {
                $q->update($data);
                $cid = $old->id;
            } else {
                $cid = DB::table('vendor_capabilities')->insertGetId($data + ['tenant_id' => $w->tenant_id, 'vendor_id' => $id, 'process_id' => $i['process_id']]);
            }$this->audit($r, $w, 'capability.saved', 'vendor_capability', $cid);

            return $cid;
        });
    }

    private function rateTuple(object $w, array|object $i)
    {
        $q = $this->q($w, 'vendor_rates');
        foreach (['vendor_id', 'item_id', 'process_id', 'uom_id', 'billing_basis', 'currency'] as $key) {
            $q->where($key, ((array) $i)[$key]);
        }

        return $q;
    }

    private function rateReferences(object $w, array $i): void
    {
        foreach (['item_id' => 'items', 'process_id' => 'processes', 'uom_id' => 'uoms'] as $key => $table) {
            abort_unless($this->q($w, $table)->where('id', $i[$key])->where('status', 'active')->exists(), 404);
        }
        abort_unless($this->q($w, 'vendor_capabilities')->where('vendor_id', $i['vendor_id'])->where('process_id', $i['process_id'])->where('status', 'active')->exists(), 409, 'Active vendor capability required.');
        $item = $this->q($w, 'items')->where('id', $i['item_id'])->first();
        abort_unless((string) $item->base_uom_id === (string) $i['uom_id'], 409, 'This release supports base-unit rates only.');
    }

    public function rate(Request $r, object $w, string $id, array $i): string
    {
        $i['vendor_id'] = $id;
        $i['currency'] = 'INR';
        $i['effective_from'] .= ' 00:00:00';
        $i['effective_to'] = empty($i['effective_to']) ? null : $i['effective_to'].' 00:00:00';

        return $this->write($r, $w, 'tenant.mas-03.createRate', 'vm.rate.'.$id, $i, function () use ($r, $w, $id, $i) {
            $this->active($w, $id);
            $this->rateReferences($w, $i);
            $version = (int) $this->rateTuple($w, $i)->max('version') + 1;
            $rid = DB::table('vendor_rates')->insertGetId($i + ['tenant_id' => $w->tenant_id, 'version' => $version, 'status' => 'draft', 'precedence' => 0]);
            $this->audit($r, $w, 'rate.created', 'vendor_rate', $rid);

            return $rid;
        });
    }

    public function transitionRate(Request $r, object $w, string $id, string $rid, array $i): string
    {
        $action = $i['action'];
        $permission = 'tenant.mas-03.'.$action.'Rate';

        return $this->write($r, $w, $permission, 'vm.rate.'.$action.'.'.$rid, $i + ['vendor_id' => $id], function () use ($r, $w, $id, $rid, $i, $action) {
            $this->active($w, $id);
            $rate = $this->q($w, 'vendor_rates')->where('vendor_id', $id)->where('id', $rid)->first() ?? abort(404);
            $next = match ($action) {
                'submit' => 'submitted','approve' => 'approved','reject' => 'rejected'
            };
            abort_unless($rate->status === ($action === 'submit' ? 'draft' : 'submitted'), 409, 'Rate state changed.');
            if ($action === 'approve') {
                $this->rateReferences($w, (array) $rate);
                $q = $this->rateTuple($w, $rate)->where('status', 'approved')->where('id', '!=', $rid)->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>', $rate->effective_from));
                if ($rate->effective_to !== null) {
                    $q->where('effective_from', '<', $rate->effective_to);
                }
                abort_if($q->exists(), 409, 'An approved rate overlaps this half-open UTC period.');
            }
            $data = ['status' => $next, 'updated_at' => now()];
            if ($action === 'approve') {
                $data['approved_by'] = $w->membership_id;
            }
            $this->q($w, 'vendor_rates')->where('id', $rid)->update($data);
            $this->audit($r, $w, 'rate.'.$next, 'vendor_rate', $rid, $i['reason']);

            return $rid;
        });
    }

    public function closeRate(Request $r, object $w, string $id, string $rid, array $i): string
    {
        return $this->write($r, $w, 'tenant.mas-03.approveRate', 'vm.rate.close.'.$rid, $i + ['vendor_id' => $id], function () use ($r, $w, $id, $rid, $i) {
            $this->active($w, $id);
            $rate = $this->q($w, 'vendor_rates')->where('vendor_id', $id)->where('id', $rid)->first() ?? abort(404);
            $end = $i['effective_to'].' 00:00:00.000000';
            abort_unless($rate->status === 'approved' && $end > now()->format('Y-m-d H:i:s') && $end > $rate->effective_from && ($rate->effective_to === null || $end < $rate->effective_to), 409, 'Choose a future end after the start and before any existing end.');
            abort_unless(($i['expected_end'] ?? null) === ($rate->effective_to ?? null), 409, 'Rate changed; reload.');
            $this->q($w, 'vendor_rates')->where('id', $rid)->update(['effective_to' => $end, 'updated_at' => now()]);
            $this->audit($r, $w, 'rate.closed', 'vendor_rate', $rid, $i['reason'].' | Old end: '.($rate->effective_to ?? 'none').' | New end: '.$end);

            return $rid;
        });
    }

    public function document(Request $r, object $w, string $id, array $i): string
    {
        return $this->write($r, $w, 'tenant.mas-01.updateVendor', 'vm.document.'.$id, $i, function () use ($r, $w, $id, $i) {
            $this->active($w, $id);
            abort_if($this->q($w, 'vendor_document_register')->where('vendor_id', $id)->where('document_type', $i['document_type'])->where('reference', $i['reference'])->exists(), 409, 'Document reference exists.');
            $did = DB::table('vendor_document_register')->insertGetId($i + ['tenant_id' => $w->tenant_id, 'vendor_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            $this->audit($r, $w, 'document.registered', 'vendor_document', $did);

            return $did;
        });
    }

    public function retireDocument(Request $r, object $w, string $id, string $did, array $i): string
    {
        return $this->write($r, $w, 'tenant.mas-01.updateVendor', 'vm.document.retire.'.$did, $i + ['vendor_id' => $id], function () use ($r, $w, $id, $did, $i) {
            $this->vendor($w, $id);
            abort_unless($this->q($w, 'vendor_document_register')->where('vendor_id', $id)->where('id', $did)->where('status', 'active')->update(['status' => 'retired', 'updated_at' => now()]) === 1, 404);
            $this->audit($r, $w, 'document.retired', 'vendor_document', $did, $i['reason']);

            return $did;
        });
    }

    public const CSV_HEADER = ['code', 'legal_name', 'display_name', 'gstin', 'line1', 'line2', 'city', 'state', 'postal_code', 'payment_days'];

    public function parseCsv(string $path): array
    {
        $f = fopen($path, 'rb');
        if (! $f) {
            throw ValidationException::withMessages(['file' => 'Cannot open CSV.']);
        }
        try {
            $head = fgetcsv($f, 0, ',', '"', '');
            if (is_array($head)) {
                $head[0] = preg_replace('/^\xEF\xBB\xBF/', '', $head[0] ?? '');
            }if ($head !== self::CSV_HEADER) {
                throw ValidationException::withMessages(['file' => 'CSV header must match the template.']);
            }$rows = [];
            $seen = [];
            $n = 1;
            while (($row = fgetcsv($f, 0, ',', '"', '')) !== false) {
                $n++;
                if ($row === [null]) {
                    continue;
                }if (! mb_check_encoding($row, 'UTF-8')) {
                    throw ValidationException::withMessages(['file' => "Invalid UTF-8 at row {$n}."]);
                }if (count($rows) >= config('vendormaster.import_rows') || count($row) !== count($head)) {
                    throw ValidationException::withMessages(['file' => "Invalid column count or row limit at row {$n}."]);
                }$i = array_combine($head, array_map(fn ($v) => trim((string) $v) === '' ? null : trim((string) $v), $row));
                $v = Validator::make($i, self::profileRules(true));
                if ($v->fails()) {
                    throw ValidationException::withMessages(['file' => "Row {$n}: ".$v->errors()->first()]);
                }$code = strtoupper($i['code']);
                if (isset($seen[$code])) {
                    throw ValidationException::withMessages(['file' => "Duplicate code at row {$n}."]);
                }$seen[$code] = true;
                $rows[] = $v->validated();
            }
            if (! $rows) {
                throw ValidationException::withMessages(['file' => 'No data rows.']);
            }

            return $rows;
        } finally {
            fclose($f);
        }
    }

    public function import(Request $r, object $w, array $rows): string
    {
        return $this->write($r, $w, 'tenant.mas-01.createVendor', 'vm.import', $rows, function () use ($r, $w, $rows) {
            $first = null;
            foreach ($rows as $i) {
                $id = $this->insertVendor($r, $w, $i);
                $first ??= $id;
            }$this->audit($r, $w, 'import.completed', 'vendor', $first, 'Imported '.count($rows).' vendors.');

            return $first;
        });
    }

    public static function safeCsv($value): string
    {
        $s = (string) $value;

        return preg_match('/^[\x00-\x20]*[=+@-]|^[\t\r\n]/', $s) ? "'".$s : $s;
    }
}
