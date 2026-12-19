<?php

namespace App\Actions\Users;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * A user changes his own password after proving the current one. One password per family: for the
 * guardian or any child the whole family changes together. Every affected account gets
 * password_changed_at = now, so API tokens issued before it stop working. The audit row never
 * carries the password. Returns how many accounts changed.
 */
class ChangeOwnPassword
{
    public function __invoke(User $user, string $current, string $new): int
    {
        if (! Hash::check($current, $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'كلمة السر الحالية غلط.']);
        }

        return DB::transaction(function () use ($user, $new) {
            $ids = $this->familyIds($user);
            $now = now();

            User::whereIn('id', $ids)->update(['password' => Hash::make($new), 'password_changed_at' => $now]);

            AuditLog::record($user, 'account.password_changed', $user, null, ['accounts' => $ids->count()]);

            return $ids->count();
        });
    }

    /** the account itself, plus (for a guardian or a child) the guardian and all his children */
    private function familyIds(User $user): Collection
    {
        $owners = $user->guardians()->pluck('users.id');
        $owners = $owners->isEmpty() ? collect([$user->id]) : $owners;

        return User::query()->whereIn('id', $owners)
            ->orWhereIn('id', DB::table('guardian_student')->whereIn('guardian_id', $owners)->select('student_id'))
            ->pluck('id')->push($user->id)->unique()->values();
    }
}
