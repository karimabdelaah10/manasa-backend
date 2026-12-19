<?php

namespace App\Actions\Councils;

use App\Enums\CouncilStatus;
use App\Enums\CouncilType;
use App\Models\AuditLog;
use App\Models\Council;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** a council: one teacher, its students, fixed weekly slots (in the teacher's zone) and a start date */
class CreateCouncil
{
    /**
     * @param  array{name?: ?string, type: string, starts_at: string, ends_at?: ?string, slots: array}  $data  slots already normalised
     * @param  array<int>  $studentIds
     */
    public function __invoke(User $teacher, User $by, array $data, array $studentIds): Council
    {
        return DB::transaction(function () use ($teacher, $by, $data, $studentIds) {
            $council = Council::create([
                'name' => $data['name'] ?: null,
                'type' => CouncilType::from($data['type']),
                'teacher_id' => $teacher->id,
                'created_by' => $by->id,
                'starts_at' => $data['starts_at'],
                'ends_at' => $data['ends_at'] ?? null,
                'weekly_slots' => $data['slots'],
                'status' => CouncilStatus::Active,
            ]);
            $council->students()->attach($studentIds);

            AuditLog::record($by, 'council.created', $council, null, [
                'name' => $council->name,
                'type' => $council->type->value,
                'teacher_id' => $teacher->id,
                'starts_at' => $council->starts_at->toDateString(),
                'weekly_slots' => $council->weekly_slots,
                'student_ids' => array_values($studentIds),
            ]);

            return $council;
        });
    }
}
