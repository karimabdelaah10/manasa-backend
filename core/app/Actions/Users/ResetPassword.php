<?php

namespace App\Actions\Users;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\GeneratedPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * A new generated password, returned once to be shown to the admin. The audit row says a reset
 * happened; it never carries the password. For an account owner the whole family changes together
 * (the children share the owner's password).
 */
class ResetPassword
{
    public function __invoke(User $target, User $by): string
    {
        $plain = GeneratedPassword::make();

        DB::transaction(function () use ($target, $by, $plain) {
            $hash = Hash::make($plain);
            $ids = $target->children()->pluck('users.id')->push($target->id);
            User::whereIn('id', $ids)->update(['password' => $hash]);

            AuditLog::record($by, 'user.password_reset', $target, null, ['accounts' => $ids->count()]);
        });

        return $plain;
    }
}
