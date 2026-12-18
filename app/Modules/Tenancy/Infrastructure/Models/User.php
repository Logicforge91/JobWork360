<?php

namespace App\Modules\Tenancy\Infrastructure\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens;

    protected $table = 'users';

    protected $guarded = ['*'];

    protected $hidden = ['password_hash', 'mfa_ciphertext', 'mfa_last_step'];

    protected $rememberTokenName = '';

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'mfa_confirmed_at' => 'datetime', 'auth_version' => 'integer'];
    }

    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }
}
