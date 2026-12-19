<?php

namespace App\Http\Resources;

use App\Support\Zone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A council for the API (the controller must load `students`, `teacher.country`, `batches`).
 * Request attributes decide who is shown:
 *  - `council_students` (teacher): all the council's students under `students`
 *  - `my_student_ids` (student / guardian): only his own kids under `my_students`; other students' names are never sent
 * `weekly_slots` are in the teacher's zone (`teacher_timezone`).
 */
class CouncilResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $batch = $this->currentBatch();
        $mine = $request->attributes->get('my_student_ids');
        $person = fn ($s) => ['id' => $s->id, 'name' => $s->name];

        return [
            'id' => $this->id,
            'name' => $this->displayName(),
            'type' => $this->type->value,
            'status' => $this->status->value,
            'starts_at' => $this->starts_at->toDateString(),
            'ends_at' => $this->ends_at?->toDateString(),
            'teacher' => ['id' => $this->teacher_id, 'name' => $this->teacher->name],
            'teacher_timezone' => Zone::of($this->teacher),
            'weekly_slots' => $this->weekly_slots,
            'students_count' => $this->students->count(),
            'students' => $this->when($request->attributes->get('council_students') === true, fn () => $this->students->map($person)->values()),
            'my_students' => $this->when($mine !== null, fn () => $this->students->whereIn('id', $mine ?? [])->map($person)->values()),
            'current_batch' => $batch ? [
                'id' => $batch->id, 'sessions_count' => $batch->sessions_count, 'done' => $batch->doneCount(),
                'remaining' => $batch->remaining(), 'status' => $batch->status->value,
            ] : null,
        ];
    }
}
