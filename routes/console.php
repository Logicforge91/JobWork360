<?php

use App\Modules\Notifications\Application\NotificationEngine;
use App\Modules\Reporting\Application\ReportWorkflow;
use App\Modules\Tenancy\Application\Services\TeamCatalogue;
use App\Modules\Tenancy\Application\Services\WorkspaceAccess;
use App\Modules\Tenancy\Infrastructure\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

Artisan::command('jw:platform-access {email} {role} {--revoke}', function () {
    $email = strtolower(trim((string) $this->argument('email')));
    $role = (string) $this->argument('role');
    $revoke = (bool) $this->option('revoke');
    if (! array_key_exists($role, config('platform.roles', []))) {
        $this->error('Unknown role.');

        return 1;
    }
    $user = User::where('email', $email)->first();
    if (! $user || (! $revoke && ($user->status !== 'active' || ! $user->email_verified_at || ! $user->mfa_confirmed_at))) {
        $this->error('Grant requires an existing active, verified MFA-enrolled user.');

        return 1;
    }
    if (! $this->confirm(($revoke ? 'Revoke ' : 'Grant ').$role.' for '.$user->email.'? This is a privileged shell operation.')) {
        return 1;
    }
    DB::transaction(function () use ($user, $role, $revoke) {
        $fresh = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
        if (! $revoke && ($fresh->status !== 'active' || ! $fresh->email_verified_at || ! $fresh->mfa_confirmed_at)) {
            throw new RuntimeException('Account no longer eligible.');
        }
        $query = DB::table('platform_admins')->where('user_id', $fresh->id)->where('role_code', $role);
        $existing = $query->lockForUpdate()->first();
        if ($revoke) {
            if ($existing) {
                $query->update(['status' => 'revoked', 'revoked_at' => now(), 'updated_at' => now()]);
            }
        } else {
            $values = ['status' => 'active', 'granted_at' => now(), 'revoked_at' => null, 'updated_at' => now()];
            if ($existing) {
                $query->update($values);
            } else {
                DB::table('platform_admins')->insert($values + ['user_id' => $fresh->id, 'role_code' => $role]);
            }
        }
        DB::table('platform_audit_events')->insert(['actor_user_id' => null, 'action_code' => $revoke ? 'operator.revoke' : 'operator.grant', 'correlation_id' => (string) Str::uuid(), 'occurred_at' => now(), 'metadata_json' => json_encode(['source' => 'privileged_cli', 'target_user_id' => (string) $fresh->id, 'role' => $role], JSON_THROW_ON_ERROR)]);
        // Force a new login + MFA after privilege changes.
        DB::table('auth_sessions')->where('user_id', $fresh->id)->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
    }, 3);
    $this->info('Platform grant updated. Sign in again.');

    return 0;
})->purpose('Explicitly grant or revoke platform roles; never creates default administrators');

// Separate operator identity: no tenant membership or platform grant is created here.
Artisan::command('jw:platform-user {email}', function () {
    $email = strtolower(trim((string) $this->argument('email')));
    $name = $this->ask('Operator display name');
    $password = $this->secret('Choose a unique password (at least 12 characters, max 72 bytes)');
    $confirmation = $this->secret('Repeat password');
    $validator = Validator::make(['email' => $email, 'name' => $name, 'password' => $password, 'password_confirmation' => $confirmation], ['email' => 'required|email:rfc|max:255|unique:users,email', 'name' => 'required|string|max:160', 'password' => ['required', 'string', 'min:12', 'max:72', 'confirmed', function ($a, $v, $fail) {
        if (strlen($v) > 72) {
            $fail('Password exceeds 72 bytes.');
        }
    }]]);
    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $error) {
            $this->error($error);
        }

        return 1;
    }
    if (! $this->confirm('Create an unverified identity without tenant or platform permissions?')) {
        return 1;
    }
    DB::transaction(function () use ($email, $name, $password) {
        $user = User::forceCreate(['email' => $email, 'name' => $name, 'password_hash' => Hash::make($password), 'status' => 'active', 'auth_version' => 1]);
        DB::table('platform_audit_events')->insert(['actor_user_id' => null, 'action_code' => 'operator.identity.created', 'correlation_id' => (string) Str::uuid(), 'occurred_at' => now(), 'metadata_json' => json_encode(['source' => 'privileged_cli', 'target_user_id' => (string) $user->id], JSON_THROW_ON_ERROR)]);
    });
    $this->info('Identity created without privileges. Sign in, request a verification email, and enroll MFA before granting a role.');

    return 0;
})->purpose('Create a separate unprivileged platform identity for subsequent verified enrollment');

Artisan::command('jw:team-owner {tenantSlug} {email}', function () {
    $slug = (string) $this->argument('tenantSlug');
    $email = strtolower(trim((string) $this->argument('email')));
    $tenant = DB::table('tenants')->where('slug', $slug)->where('status', 'active')->first();
    $user = User::where('email', $email)->first();
    if (! $tenant || ! $user || $user->status !== 'active' || ! $user->email_verified_at || ! $user->mfa_confirmed_at) {
        $this->error('Requires an active tenant and verified MFA-enrolled identity.');

        return 1;
    }
    if (! $this->confirm('Grant protected team-owner access to '.$email.' in '.$slug.'? Verify ownership independently first.')) {
        return 1;
    }
    DB::transaction(function () use ($tenant, $user, $slug) {
        abort_unless(DB::table('tenants')->where('id', $tenant->id)->lockForUpdate()->first()?->status === 'active', 409);
        $fresh = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
        abort_unless($fresh->status === 'active' && $fresh->email_verified_at && $fresh->mfa_confirmed_at, 403);
        $w = app(WorkspaceAccess::class)->resolve($fresh->id, $slug);
        app(TeamCatalogue::class)->grantOwner($tenant->id, $w->membership_id);
        DB::table('audit_events')->insert(['tenant_id' => $tenant->id, 'actor_user_id' => null, 'membership_id' => $w->membership_id, 'action_code' => 'team.owner.granted', 'resource_type' => 'membership', 'resource_id' => $w->membership_id, 'correlation_id' => (string) Str::uuid(), 'occurred_at' => now(), 'reason' => 'Explicit privileged CLI grant; ownership reviewed by operator']);
        DB::table('auth_sessions')->where('user_id', $fresh->id)->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
    }, 3);
    $this->info('Protected owner grant recorded. Sign in again.');

    return 0;
})->purpose('Bootstrap a tenant owner without granting platform privileges');

Artisan::command('jw:mis-run', function () {
    $result = app(ReportWorkflow::class)->runDue();
    $this->info('MIS completed: '.$result['completed'].'; paused failures: '.$result['failed']);

    return $result['failed'] > 0 ? 1 : 0;
})->purpose('Generate private scheduled MIS snapshots under current authorization');
Schedule::command('jw:mis-run')->everyFiveMinutes()->withoutOverlapping(10)->when(fn () => config('mis.enabled') && config('mis.scheduler_enabled'));

Artisan::command('jw:notifications-tick', function () {
    $r = app(NotificationEngine::class)->run();
    $this->info('In-app: '.$r['in_app'].'; email jobs queued: '.$r['queued'].'; errors: '.$r['errors']);

    return $r['errors'] > 0 ? 1 : 0;
})->purpose('Process managed notification outbox, reminders and email queue');
Schedule::command('jw:notifications-tick')->everyFiveMinutes()->withoutOverlapping(10)->when(fn () => config('notifications.enabled') && config('notifications.scheduler_enabled'));

Artisan::command('jw:compliance-cleanup {--older-than=} {--disk=}', function () {
    $diskName = (string) ($this->option('disk') ?: config('documents.disk', 'compliance'));
    $olderThan = max(1, (int) ($this->option('older-than') ?: config('documents.cleanup_grace_minutes', 60)));
    $cutoff = now()->subMinutes($olderThan)->getTimestamp();
    $disk = Storage::disk($diskName);
    $referenced = DB::table('managed_compliance_versions')->pluck('storage_key')->flip();
    $removed = 0;
    $skipped = 0;

    foreach ($disk->allFiles() as $path) {
        if (preg_match('/^[a-f0-9]{64}$/D', basename($path)) !== 1) {
            continue;
        }
        if ($referenced->has(basename($path))) {
            continue;
        }
        if ($disk->lastModified($path) > $cutoff) {
            $skipped++;

            continue;
        }
        if ($disk->delete($path)) {
            $removed++;
        }
    }

    $this->info("Compliance cleanup removed {$removed} orphaned file(s) from [{$diskName}].");
    if ($skipped > 0) {
        $this->line("Skipped {$skipped} recent orphaned file(s); run again after {$olderThan} minutes.");
    }

    return 0;
})->purpose('Remove unreferenced compliance files left by interrupted uploads');
Schedule::command('jw:compliance-cleanup')
    ->dailyAt('02:30')
    ->withoutOverlapping(10)
    ->when(fn () => config('documents.enabled'));
