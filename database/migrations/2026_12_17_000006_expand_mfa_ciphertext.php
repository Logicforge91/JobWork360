<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $missing = [];

        foreach ([
            'password_hash',
            'mfa_ciphertext',
            'mfa_confirmed_at',
            'auth_version',
            'status',
            'mfa_last_step',
        ] as $column) {
            if (! Schema::hasColumn('users', $column)) {
                $missing[] = $column;
            }
        }

        if ($missing !== []) {
            Schema::table('users', function (Blueprint $table) use ($missing): void {
                if (in_array('password_hash', $missing, true)) {
                    $table->string('password_hash')->nullable();
                }
                if (in_array('mfa_ciphertext', $missing, true)) {
                    $table->text('mfa_ciphertext')->nullable();
                }
                if (in_array('mfa_confirmed_at', $missing, true)) {
                    $table->timestamp('mfa_confirmed_at')->nullable();
                }
                if (in_array('auth_version', $missing, true)) {
                    $table->unsignedInteger('auth_version')->default(1);
                }
                if (in_array('status', $missing, true)) {
                    $table->string('status')->default('active');
                }
                if (in_array('mfa_last_step', $missing, true)) {
                    $table->unsignedBigInteger('mfa_last_step')->nullable();
                }
            });
        }

        if (! in_array('mfa_ciphertext', $missing, true)) {
            Schema::table('users', function (Blueprint $table): void {
                $table->text('mfa_ciphertext')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('mfa_ciphertext')->nullable()->change();
        });
    }
};
