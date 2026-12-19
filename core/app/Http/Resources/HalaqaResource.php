<?php

namespace App\Http\Resources;

use App\Enums\HalaqaStatus;
use App\Support\Zone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Times: `scheduled_at` is UTC («...Z»); `scheduled_at_local` is the same instant in the viewer's zone (`timezone`).
 * `attendances` carries only what the controller loaded (a student or guardian gets only his own kids' rows).
 */
class HalaqaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $viewer = $request->user('api');
        $viewer?->loadMissing('country');

        return [
            'id' => $this->id,
            'council_id' => $this->council_id,
            'council_name' => $this->whenLoaded('council', fn () => $this->council->displayName()),
            'scheduled_at' => Zone::iso($this->scheduled_at),
            'scheduled_at_local' => Zone::isoLocal($this->scheduled_at, $viewer),
            'timezone' => Zone::of($viewer),
            'duration_minutes' => $this->duration_minutes,
            'status' => $this->status->value,
            'not_held_reason' => $this->not_held_reason?->value,
            'is_makeup' => $this->is_makeup,
            'makeup_of_id' => $this->makeup_of_id,
            'rescheduled_from_id' => $this->rescheduled_from_id,
            'batch_id' => $this->batch_id,
            'locked' => $this->isLocked(),
            'can_report' => $this->canBeReportedBy($viewer),
            'reported' => $this->isReported(),
            'reported_at' => Zone::iso($this->reported_at),
            'approved' => $this->isApproved(),
            'approved_at' => Zone::iso($this->approved_at),
            'attendances' => AttendanceResource::collection($this->whenLoaded('attendances')),
        ];
    }

    /** the same rules the report action enforces: the council's own teacher, not locked, not approved, a reportable status, and its time has come */
    private function canBeReportedBy($viewer): bool
    {
        return $viewer !== null
            && $this->relationLoaded('council')
            && (int) $this->council->teacher_id === (int) $viewer->id
            && ! $this->isLocked()
            && ! $this->isApproved()
            && ! $this->scheduled_at->isFuture()
            && in_array($this->status, [HalaqaStatus::Scheduled, HalaqaStatus::Held, HalaqaStatus::NotHeld], true);
    }
}
