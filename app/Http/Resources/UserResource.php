<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'student_number' => $this->student_number,
            'gender' => $this->gender,
            'status' => $this->status->value,
            'roles' => $this->getRoleNames()->values(),
            'children' => UserResource::collection($this->whenLoaded('children')),
        ];
    }
}
