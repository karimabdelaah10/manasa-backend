<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AttendanceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $range = fn (array $f) => $this->{$f[0]} === null ? null : [
            'from' => ['surah' => $this->{$f[0]}, 'ayah' => $this->{$f[1]}],
            'to' => ['surah' => $this->{$f[2]}, 'ayah' => $this->{$f[3]}],
        ];

        return [
            'student_id' => $this->student_id,
            'student_name' => $this->whenLoaded('student', fn () => $this->student->name),
            'status' => $this->status->value,
            'new' => $range(['new_from_surah', 'new_from_ayah', 'new_to_surah', 'new_to_ayah']),
            'review' => $range(['review_from_surah', 'review_from_ayah', 'review_to_surah', 'review_to_ayah']),
            'rating' => $this->rating?->value,
            'note' => $this->note,
        ];
    }
}
