<?php

namespace App\Http\Resources;

use App\Support\Zone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PostponementRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $viewer = $request->user('api');
        $viewer?->loadMissing('country');

        return [
            'id' => $this->id,
            'halaqa_id' => $this->halaqa_id,
            'halaqa_at' => $this->whenLoaded('halaqa', fn () => Zone::iso($this->halaqa->scheduled_at)),
            'halaqa_at_local' => $this->whenLoaded('halaqa', fn () => Zone::isoLocal($this->halaqa->scheduled_at, $viewer)),
            'timezone' => Zone::of($viewer),
            'council_id' => $this->whenLoaded('halaqa', fn () => $this->halaqa->council_id),
            'council_type' => $this->whenLoaded('halaqa', fn () => $this->halaqa->council->type->value),
            'student' => ['id' => $this->student_id, 'name' => $this->whenLoaded('student', fn () => $this->student->name)],
            'reason' => $this->reason,
            'status' => $this->status->value,
            'escalated_at' => Zone::iso($this->escalated_at),
            'decided_at' => Zone::iso($this->decided_at),
            'new_halaqa_id' => $this->new_halaqa_id,
            'created_at' => $this->created_at?->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }
}
