<?php

namespace App\Http\Controllers\Web;

use App\Modules\Tenancy\Application\Services\AccountSecurity;
use App\Modules\Tenancy\Application\Services\SessionRegistry;
use App\Modules\Tenancy\Application\Services\VendorOnboarding;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

final class VendorOnboardingController
{
    public function __construct(private VendorOnboarding $service) {}

    private function w(Request $r): object
    {
        abort_unless(config('vendorportal.enabled'), 404);

        return $r->attributes->get('manufacturerWorkspace');
    }

    private function page(Request $r, string $view, array $data = [])
    {
        return view('vendoradmin.'.$view, $data + ['workspace' => $this->w($r), 'grants' => $r->attributes->get('manufacturerGrants')]);
    }

    public function reports(Request $r)
    {
        return $this->page($r, 'reports', ['items' => $this->service->reports($this->w($r))]);
    }

    public function index(Request $r)
    {
        return $this->page($r, 'index', ['items' => $this->service->vendors($this->w($r))]);
    }

    public function show(Request $r, string $tenantSlug, string $id)
    {
        $w = $this->w($r);

        return $this->page($r, 'show', ['vendor' => $this->service->vendor($w, $id), 'contacts' => $this->service->contacts($w, $id), 'invitations' => $this->service->invitations($w, $id)]);
    }

    public function create(Request $r)
    {
        $w = $this->w($r);
        $id = $this->service->create($r, $w, $r->validate(['code' => 'required|alpha_dash:ascii|max:32', 'legal_name' => 'required|string|max:160', 'display_name' => 'required|string|max:160']));

        return redirect()->route('vendoradmin.show', [$w->slug, $id])->with('status', 'Vendor created.');
    }

    public function invite(Request $r, string $tenantSlug, string $id)
    {
        return back()->with('status', $this->service->invite($r, $this->w($r), $id, $r->validate(['name' => 'required|string|max:160', 'email' => 'required|email:rfc|max:255', 'phone' => 'nullable|string|max:80'])));
    }

    public function revoke(Request $r, string $tenantSlug, string $id, string $invite)
    {
        $this->service->revoke($r, $this->w($r), $id, $invite);

        return back()->with('status', 'Invitation revoked.');
    }

    public function disable(Request $r, string $tenantSlug, string $id, string $contact)
    {
        $this->service->disable($r, $this->w($r), $id, $contact);

        return back()->with('status', 'Contact disabled.');
    }

    public function join(Request $r, string $tenantSlug, string $token)
    {
        abort_unless(config('vendorportal.enabled'), 404);

        return response()->view('vendoradmin.join', ['invitation' => $this->service->invitation($tenantSlug, $token), 'token' => $token])->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function identity(Request $r, string $tenantSlug, string $token)
    {
        abort_unless(config('vendorportal.enabled'), 404);
        $data = $r->validate(['name' => 'required|string|max:160', 'password' => ['required', 'string', 'min:12', 'max:72', 'confirmed', function ($a, $v, $fail) {
            if (strlen($v) > 72) {
                $fail('Use at most 72 bytes.');
            }
        }], 'consent' => 'accepted']);
        try {
            $u = $this->service->identity($tenantSlug, $token, $data);
        } catch (QueryException $e) {
            if ((string) $e->getCode() === '23000') {
                abort(409, 'Sign in or recover your account.');
            }throw $e;
        }app(SessionRegistry::class)->start($r, $u);
        try {
            app(AccountSecurity::class)->sendVerification($u);
        } catch (TransportExceptionInterface) {
        }

        return redirect()->route('verification.notice')->with('status', 'Verify email, complete MFA, then reopen the invitation.');
    }

    public function accept(Request $r, string $tenantSlug, string $token)
    {
        abort_unless(config('vendorportal.enabled'), 404);
        $id = $this->service->accept($r, $tenantSlug, $token);

        return redirect()->route('vendor.dashboard', [$tenantSlug, $id])->with('status', 'Vendor workspace activated.');
    }
}
