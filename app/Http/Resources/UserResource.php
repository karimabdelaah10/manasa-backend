<?php

namespace App\Http\Resources;

use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Enums\Role;
use App\Support\Zone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The account as the API shows it (login, /auth/me, refresh).
 * - everyone: country, joined_at, email
 * - student / guardian: is_child (a child account = one with a student number), age (only when a birth date is stored)
 * - teacher: `teacher` = what was written in his approved application (bio, riwayat, years, memorized juz, teaches,
 *   availability), whether an ijazah file was uploaded, and his responsible admin (name only).
 *   A teacher the dashboard created has no application, so those fields are null.
 */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isTeacher = $this->hasRole(Role::Teacher->value);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'country_code' => $this->country_code,
            'email' => $this->email,
            'student_number' => $this->student_number,
            'gender' => $this->gender,
            'status' => $this->status->value,
            'roles' => $this->getRoleNames()->values(),
            'country' => $this->country ? [
                'id' => $this->country->id,
                'name' => $this->country->name_ar,
                'code' => $this->country->iso2,
            ] : null,
            'joined_at' => Zone::iso($this->created_at),
            'is_child' => $this->student_number !== null,
            $this->mergeWhen($this->birth_date !== null, fn () => ['age' => $this->birth_date->age]),
            $this->mergeWhen($isTeacher, fn () => ['teacher' => $this->teacherProfile()]),
            'children' => UserResource::collection($this->whenLoaded('children')),
        ];
    }

    private function teacherProfile(): array
    {
        $application = $this->registrationRequests()
            ->where('type', RequestType::Teacher->value)
            ->where('status', RequestStatus::Approved->value)
            ->with('files')->latest('id')->first();
        $p = $application?->payload ?? [];

        return [
            'bio' => $p['bio'] ?? null,
            'riwayat' => $application ? array_values($p['riwayat'] ?? []) : null,
            'has_ijazah' => $application ? $application->files->contains('kind', 'ijazah') : null,
            'years_experience' => $p['years_experience'] ?? null,
            'memorized_juz' => $p['memorized_juz'] ?? null,
            'teaches' => $application ? array_values($p['teaches'] ?? []) : null,
            'availability' => $p['availability'] ?? null,
            'responsible_admin' => ($admin = $this->currentAdmin()) ? ['name' => $admin->name] : null,
        ];
    }
}
