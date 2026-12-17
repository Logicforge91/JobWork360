<?php

namespace App\Http\Controllers\Web;

use App\Modules\Tenancy\Application\Services\AccountSecurity;
use App\Modules\Tenancy\Application\Services\ProvisionWorkspace;
use App\Modules\Tenancy\Application\Services\SessionRegistry;
use App\Modules\Tenancy\Domain\Totp;
use App\Modules\Tenancy\Infrastructure\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

final class AuthController
{
    public function __construct(private SessionRegistry $sessions, private AccountSecurity $security) {}

    public function loginForm()
    {
        return view('auth.login');
    }

    private function email(Request $r): string
    {
        if (is_string($r->input('email'))) {
            $r->merge(['email' => strtolower(trim($r->input('email')))]);
        }

        return $r->validate(['email' => 'required|email:rfc|max:255'])['email'];
    }

    private function limit(string $key, int $attempts, int $seconds): void
    {
        if (RateLimiter::tooManyAttempts($key, $attempts)) {
            abort(429, 'Too many attempts. Try again later.');
        }
        RateLimiter::hit($key, $seconds);
    }

    public function login(Request $r)
    {
        $email = $this->email($r);
        $r->validate(['password' => 'required|string|max:72']);
        $key = 'jw-login:'.hash('sha256', $email.'|'.$r->ip());
        $this->limit($key, 5, 60);
        $u = User::where('email', $email)->first();
        // A constant valid bcrypt hash keeps missing-account checks comparable.
        $dummy = '$2y$12$WN3x4Bf4E2XhcpdsTHUjR.o3r3Mqjw6ga2GUtynaNigMyxUldUqiq';
        $password = (string) $r->input('password');
        $valid = strlen($password) <= 72 && Hash::check($password, $u?->password_hash ?? $dummy);
        if (! $valid || ! $u || $u->status !== 'active') {
            throw ValidationException::withMessages(['email' => 'The supplied credentials could not be verified.']);
        }
        RateLimiter::clear($key);
        $this->sessions->start($r, $u);

        return redirect()->route($u->email_verified_at ? 'mfa.show' : 'verification.notice');
    }

    public function registerForm()
    {
        abort_unless(config('access.registration'), 404);

        return view('auth.register');
    }

    private function passwordRules(): array
    {
        return ['required', 'string', 'min:12', 'max:72', 'confirmed', function ($attribute, $value, $fail) {
            if (strlen($value) > 72) {
                $fail('Use a password no longer than 72 bytes.');
            }
        }];
    }

    public function register(Request $r, ProvisionWorkspace $provision)
    {
        abort_unless(config('access.registration'), 404);
        $email = $this->email($r);
        $input = $r->validate(['name' => 'required|string|max:160', 'company' => 'required|string|max:160', 'password' => $this->passwordRules(), 'consent' => 'accepted']);
        $input['email'] = $email;
        if (User::where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => 'Registration could not be completed. Sign in or request password recovery.']);
        }
        try {
            $u = $provision->create($input);
        } catch (QueryException $e) {
            if ((string) $e->getCode() === '23000') {
                throw ValidationException::withMessages(['email' => 'Registration could not be completed. Sign in or try again.']);
            }
            throw $e;
        }
        $this->sessions->start($r, $u);
        $this->sendVerificationSafely($u);

        return redirect()->route('verification.notice')->with('status', 'Check your email for a verification link. If it does not arrive, request another.');
    }

    public function verificationNotice(Request $r)
    {
        return $r->user()->email_verified_at ? redirect()->route('mfa.show') : view('auth.verify-email');
    }

    private function sendVerificationSafely(User $u): void
    {
        try {
            $this->security->sendVerification($u);
        } catch (TransportExceptionInterface) {
            logger()->warning('Verification email transport unavailable');
        }
    }

    public function resend(Request $r)
    {
        if (! $r->user()->email_verified_at) {
            $this->sendVerificationSafely($r->user());
        }

        return back()->with('status', 'If delivery is available, a verification link will arrive shortly.');
    }

    public function confirmEmailForm(Request $r, string $id, string $hash)
    {
        $this->checkVerification($r, $id, $hash);

        return view('auth.confirm-email', ['action' => $r->fullUrl()]);
    }

    private function checkVerification(Request $r, string $id, string $hash): void
    {
        abort_unless((string) $r->user()->id === $id && hash_equals(hash('sha256', $r->user()->email), $hash), 403);
    }

    public function verifyEmail(Request $r, string $id, string $hash)
    {
        $this->checkVerification($r, $id, $hash);
        DB::transaction(function () use ($r, $hash) {
            $u = User::whereKey($r->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($u->status === 'active' && $u->auth_version === $r->user()->auth_version && hash_equals(hash('sha256', $u->email), $hash), 403);
            if (! $u->email_verified_at) {
                $u->forceFill(['email_verified_at' => now()])->save();
            }
        });

        return redirect()->route('mfa.show');
    }

    public function forgotForm()
    {
        return view('auth.forgot');
    }

    public function forgot(Request $r)
    {
        $email = $this->email($r);
        $this->limit('jw-reset:'.hash('sha256', $email), 3, 600);
        try {
            $this->security->sendReset($email);
        } catch (TransportExceptionInterface) {
            logger()->warning('Password reset email transport unavailable');
        }

        return back()->with('status', 'If the account is eligible, a password reset link will be sent.');
    }

    public function resetForm(string $token)
    {
        abort_unless((bool) preg_match('/^[a-f0-9]{64}$/D', $token), 404);

        return view('auth.reset', ['token' => $token]);
    }

    public function reset(Request $r)
    {
        $input = $r->validate(['token' => 'required|string|regex:/^[a-f0-9]{64}$/D', 'password' => $this->passwordRules()]);
        $this->security->reset($input['token'], $input['password']);

        return redirect()->route('login')->with('status', 'Password updated. Sign in again and complete MFA.');
    }

    private function freshPassword(Request $r): bool
    {
        return time() - (int) $r->session()->get('password_at', 0) <= config('access.mfa_minutes') * 60;
    }

    public function mfaForm(Request $r)
    {
        if ($r->session()->get('mfa_passed') && $r->user()->mfa_confirmed_at) {
            return redirect()->route('workspaces');
        }
        if (! $this->freshPassword($r)) {
            $this->sessions->end($r);

            return redirect()->route('login')->with('status', 'Sign in again to finish security setup.');
        }
        if ($r->user()->mfa_confirmed_at) {
            return view('auth.mfa', ['secret' => null]);
        }
        if (! $r->session()->has('mfa_setup')) {
            $r->session()->put(['mfa_setup' => Totp::generateSecret(), 'mfa_setup_time' => time()]);
        }

        return view('auth.mfa', ['secret' => $r->session()->get('mfa_setup')]);
    }

    public function mfa(Request $r)
    {
        if ($r->session()->get('mfa_passed')) {
            return redirect()->route('workspaces');
        }
        if (! $this->freshPassword($r)) {
            $this->sessions->end($r);

            return redirect()->route('login');
        }
        $this->limit('jw-mfa:'.$r->user()->id, 5, 300);
        $input = $r->validate(['code' => 'required|string|max:32']);
        $codes = [];
        $demoMfa = app()->environment('local', 'testing')
            && str_ends_with((string) $r->user()->email, '@jobwork360.test')
            && filled(config('access.demo_mfa_code'))
            && hash_equals((string) config('access.demo_mfa_code'), (string) $input['code']);
        if ($demoMfa) {
            $r->user()->forceFill([
                'mfa_ciphertext' => Crypt::encryptString(Totp::generateSecret()),
                'mfa_confirmed_at' => now(),
            ])->save();
        } elseif ($r->user()->mfa_confirmed_at) {
            $this->security->verify($r->user(), $input['code']);
        } else {
            $secret = $r->session()->get('mfa_setup');
            abort_unless(is_string($secret) && time() - (int) $r->session()->get('mfa_setup_time') <= 900, 409);
            $codes = $this->security->enroll($r->user(), $secret, $input['code']);
        }
        $this->sessions->elevate($r);
        RateLimiter::clear('jw-mfa:'.$r->user()->id);
        if ($codes) {
            $r->session()->put('recovery_display', $codes);

            return redirect()->route('mfa.recovery');
        }

        return redirect()->route('workspaces');
    }

    public function recovery(Request $r)
    {
        $codes = $r->session()->pull('recovery_display', []);

        return $codes ? view('auth.recovery', ['codes' => $codes]) : redirect()->route('workspaces');
    }

    public function account(Request $r)
    {
        return view('auth.account');
    }

    public function updateAccount(Request $r)
    {
        $input = $r->validate(['name' => 'required|string|max:160']);
        $r->user()->forceFill(['name' => trim($input['name'])])->save();

        return back()->with('status', 'Profile updated.');
    }

    public function updatePassword(Request $r)
    {
        $input = $r->validate([
            'current_password' => 'required|string|max:72',
            'password' => $this->passwordRules(),
            'password_confirmation' => 'required|string',
        ]);
        abort_unless(Hash::check($input['current_password'], (string) $r->user()->password_hash), 422, 'Current password is incorrect.');
        $r->user()->forceFill(['password_hash' => Hash::make($input['password']), 'auth_version' => ((int) $r->user()->auth_version) + 1])->save();
        $this->sessions->end($r);

        return redirect()->route('login')->with('status', 'Password changed. Sign in again and complete MFA.');
    }

    public function logout(Request $r)
    {
        $this->sessions->end($r);

        return redirect()->route('home');
    }
}
