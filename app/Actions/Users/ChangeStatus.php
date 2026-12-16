<?php

namespace App\Actions\Users;

use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/** suspend an active account, or reactivate a suspended one (pending and rejected go through applications) */
class ChangeStatus
{
    public function __invoke(User $target, User $by, UserStatus $to): User
    {
        $from = $target->status;
        $allowed = ($to === UserStatus::Suspended && $from === UserStatus::Active)
            || ($to === UserStatus::Active && $from === UserStatus::Suspended);
        if (! $allowed) {
            throw ValidationException::withMessages(['status' => 'الحالة الحالية للحساب ('.$from->label().') مش بتسمح بالإجراء ده.']);
        }

        $target->update(['status' => $to]);
        AuditLog::record($by, $to === UserStatus::Suspended ? 'user.suspended' : 'user.reactivated', $target,
            ['status' => $from->value], ['status' => $to->value]);

        return $target;
    }
}
