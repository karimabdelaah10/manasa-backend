<?php

namespace App\Actions\Admins;

use App\Enums\Role;
use App\Models\AdminTeacherAssignment;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/** gives or takes away the admin role (taking it away only after his teachers were moved) */
class ChangeAdminRole
{
    /** an existing active user becomes an admin */
    public function promote(User $user, User $by): User
    {
        if (! $user->isActive() || $user->student_number !== null || $user->isSuperAdmin() || $user->isAdmin()) {
            throw ValidationException::withMessages(['phone' => 'المستخدم ده مينفعش يبقى أدمن (لازم يكون حساب مفعّل وليس أدمن بالفعل).']);
        }

        $user->assignRole(Role::Admin->value);
        AuditLog::record($by, 'admin.promoted', $user, ['roles' => $user->roles()->pluck('name')->diff([Role::Admin->value])->values()->all()], ['role' => Role::Admin->value]);

        return $user;
    }

    /** the admin role goes away; refused while he still has teachers */
    public function demote(User $admin, User $by): User
    {
        if (AdminTeacherAssignment::where('admin_id', $admin->id)->whereNull('ends_at')->exists()) {
            throw ValidationException::withMessages(['admin' => 'الأدمن ده لسه مسؤول عن معلمين. انقلهم لأدمن تاني الأول (استبدال الأدمن).']);
        }

        $admin->removeRole(Role::Admin->value);
        AuditLog::record($by, 'admin.role_removed', $admin, ['role' => Role::Admin->value], null);

        return $admin;
    }
}
