<?php

namespace App\Actions\Admins;

use App\Models\AdminTeacherAssignment;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/** an admin leaves: all his current teachers move to the replacement in one transaction */
class ReplaceAdmin
{
    public function __invoke(User $leaving, User $replacement, User $by): int
    {
        if ($leaving->is($replacement)) {
            throw ValidationException::withMessages(['replacement' => 'اختار أدمن تاني غير اللي هيمشي.']);
        }
        if (! $replacement->isAdmin() || ! $replacement->isActive()) {
            throw ValidationException::withMessages(['replacement' => 'البديل لازم يكون أدمن مفعّل.']);
        }

        try {
            return DB::transaction(function () use ($leaving, $replacement, $by) {
                $rows = AdminTeacherAssignment::where('admin_id', $leaving->id)->whereNull('ends_at')->lockForUpdate()->get();

                foreach ($rows as $row) {
                    $row->update(['ends_at' => now()]);
                    AdminTeacherAssignment::create([
                        'admin_id' => $replacement->id, 'teacher_id' => $row->teacher_id,
                        'starts_at' => now(), 'assigned_by' => $by->id,
                    ]);
                }

                AuditLog::record($by, 'admin.replaced', $leaving, ['admin_id' => $leaving->id], [
                    'replacement_id' => $replacement->id, 'teacher_ids' => $rows->pluck('teacher_id')->all(),
                ]);

                return $rows->count();
            });
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['replacement' => 'البديل نفسه معلم عند الأدمن اللي هيمشي، ومينفعش يكون مسؤول عن نفسه. حوّل المعلم ده لأدمن تاني الأول، أو اختار بديل غيره.']);
        }
    }
}
