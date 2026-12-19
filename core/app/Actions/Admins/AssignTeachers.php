<?php

namespace App\Actions\Admins;

use App\Enums\Role;
use App\Models\AdminTeacherAssignment;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Makes an admin responsible for these teachers. Each teacher's previous open assignment
 * (under any admin) is closed and a new one opens now. All or nothing.
 */
class AssignTeachers
{
    /** @param  array<int, int|string>  $teacherIds */
    public function __invoke(User $admin, array $teacherIds, User $by): int
    {
        $teachers = User::role(Role::Teacher->value)->whereIn('id', $teacherIds)->get();
        if ($teachers->isEmpty()) {
            throw ValidationException::withMessages(['teachers' => 'اختار معلم واحد على الأقل.']);
        }

        try {
            return DB::transaction(function () use ($admin, $teachers, $by) {
                $moved = [];
                foreach ($teachers as $teacher) {
                    $open = AdminTeacherAssignment::where('teacher_id', $teacher->id)->whereNull('ends_at')->get();
                    if ($open->contains('admin_id', $admin->id)) {
                        continue; // already his
                    }
                    $open->each->update(['ends_at' => now()]);
                    AdminTeacherAssignment::create([
                        'admin_id' => $admin->id, 'teacher_id' => $teacher->id,
                        'starts_at' => now(), 'assigned_by' => $by->id,
                    ]);
                    $moved[$teacher->id] = $open->pluck('admin_id')->first();
                }

                if ($moved) {
                    AuditLog::record($by, 'admin.teachers_assigned', $admin, ['previous_admins' => $moved], ['teacher_ids' => array_keys($moved)]);
                }

                return count($moved);
            });
        } catch (InvalidArgumentException) {
            // the model refuses an admin supervising himself; nothing was saved
            throw ValidationException::withMessages(['teachers' => 'الأدمن مينفعش يكون مسؤول عن نفسه. شيل نفسه من الاختيار.']);
        }
    }
}
