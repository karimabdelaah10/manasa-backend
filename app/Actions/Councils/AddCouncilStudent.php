<?php

namespace App\Actions\Councils;

use App\Enums\CouncilType;
use App\Models\AuditLog;
use App\Models\Council;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** adds one student to a council (never moves one from another council: not in this version) */
class AddCouncilStudent
{
    public function __invoke(Council $council, User $student, User $by): void
    {
        DB::transaction(function () use ($council, $student, $by) {
            // lock the council row so two requests cannot both add a "second" student to an individual council
            Council::whereKey($council->id)->lockForUpdate()->first();

            if ($council->students()->whereKey($student->id)->exists()) {
                throw ValidationException::withMessages(['student_id' => 'الطالب ده موجود في المجلس أصلًا.']);
            }
            if ($council->type === CouncilType::Individual && $council->students()->exists()) {
                throw ValidationException::withMessages(['student_id' => 'المجلس الفردي ليه طالب واحد بس.']);
            }

            $council->students()->attach($student->id);

            AuditLog::record($by, 'council.student_added', $council, null, ['student_id' => $student->id, 'name' => $student->name]);
        });
    }
}
