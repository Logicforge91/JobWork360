<?php
use App\Modules\Tenancy\Infrastructure\Models\User;
use Illuminate\Support\Facades\{Artisan,DB,Hash,Validator};
use Illuminate\Support\Str;

Artisan::command('jw:platform-access {email} {role} {--revoke}', function () {
    $email=strtolower(trim((string)$this->argument('email'))); $role=(string)$this->argument('role'); $revoke=(bool)$this->option('revoke');
    if (!array_key_exists($role,config('platform.roles',[]))) { $this->error('Unknown role.'); return 1; }
    $user=User::where('email',$email)->first();
    if (!$user || (!$revoke && ($user->status!=='active' || !$user->email_verified_at || !$user->mfa_confirmed_at))) { $this->error('Grant requires an existing active, verified MFA-enrolled user.'); return 1; }
    if (!$this->confirm(($revoke?'Revoke ':'Grant ').$role.' for '.$user->email.'? This is a privileged shell operation.')) return 1;
    DB::transaction(function() use($user,$role,$revoke) {
        $fresh=User::whereKey($user->id)->lockForUpdate()->firstOrFail();
        if (!$revoke && ($fresh->status!=='active' || !$fresh->email_verified_at || !$fresh->mfa_confirmed_at)) throw new \RuntimeException('Account no longer eligible.');
        $query=DB::table('platform_admins')->where('user_id',$fresh->id)->where('role_code',$role);
        $existing=$query->lockForUpdate()->first();
        if ($revoke) { if ($existing) $query->update(['status'=>'revoked','revoked_at'=>now(),'updated_at'=>now()]); }
        else {
            $values=['status'=>'active','granted_at'=>now(),'revoked_at'=>null,'updated_at'=>now()];
            if ($existing) $query->update($values); else DB::table('platform_admins')->insert($values+['user_id'=>$fresh->id,'role_code'=>$role]);
        }
        DB::table('platform_audit_events')->insert(['actor_user_id'=>null,'action_code'=>$revoke?'operator.revoke':'operator.grant','correlation_id'=>(string)Str::uuid(),'occurred_at'=>now(),'metadata_json'=>json_encode(['source'=>'privileged_cli','target_user_id'=>(string)$fresh->id,'role'=>$role],JSON_THROW_ON_ERROR)]);
        // Force a new login + MFA after privilege changes.
        DB::table('auth_sessions')->where('user_id',$fresh->id)->whereNull('revoked_at')->update(['revoked_at'=>now(),'updated_at'=>now()]);
    },3);
    $this->info('Platform grant updated. Sign in again.'); return 0;
})->purpose('Explicitly grant or revoke platform roles; never creates default administrators');

// Separate operator identity: no tenant membership or platform grant is created here.
Artisan::command('jw:platform-user {email}', function () {
    $email=strtolower(trim((string)$this->argument('email')));
    $name=$this->ask('Operator display name');
    $password=$this->secret('Choose a unique password (at least 12 characters, max 72 bytes)');
    $confirmation=$this->secret('Repeat password');
    $validator=Validator::make(['email'=>$email,'name'=>$name,'password'=>$password,'password_confirmation'=>$confirmation],['email'=>'required|email:rfc|max:255|unique:users,email','name'=>'required|string|max:160','password'=>['required','string','min:12','max:72','confirmed',function($a,$v,$fail){ if(strlen($v)>72) $fail('Password exceeds 72 bytes.'); }]]);
    if ($validator->fails()) { foreach ($validator->errors()->all() as $error) $this->error($error); return 1; }
    if (!$this->confirm('Create an unverified identity without tenant or platform permissions?')) return 1;
    DB::transaction(function() use($email,$name,$password) {
        $user=User::forceCreate(['email'=>$email,'name'=>$name,'password_hash'=>Hash::make($password),'status'=>'active','auth_version'=>1]);
        DB::table('platform_audit_events')->insert(['actor_user_id'=>null,'action_code'=>'operator.identity.created','correlation_id'=>(string)Str::uuid(),'occurred_at'=>now(),'metadata_json'=>json_encode(['source'=>'privileged_cli','target_user_id'=>(string)$user->id],JSON_THROW_ON_ERROR)]);
    });
    $this->info('Identity created without privileges. Sign in, request a verification email, and enroll MFA before granting a role.'); return 0;
})->purpose('Create a separate unprivileged platform identity for subsequent verified enrollment');