<?php

namespace App\Actions\Registration;

use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\RegistrationRequest;
use App\Models\User;
use App\Support\Codes;
use App\Support\Phone;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Creates the accounts behind a student application:
 *  - the account owner (studies themself, and/or is the guardian of the children)
 *  - one account per child, on the owner's phone and password, told apart by a student number
 * From the site nothing is active until an admin approves the request.
 * Made by an admin from the dashboard ($createdBy): the accounts are active at once, the request is
 * recorded as approved by that admin, and every account remembers who created it.
 */
class SubmitStudentApplication
{
    public function __construct(private EnsurePhoneIsFree $ensurePhoneIsFree) {}

    public function __invoke(array $data, ?User $createdBy = null): RegistrationRequest
    {
        $phone = Phone::normalize($data['owner']['phone'], $data['owner']['country_code']);
        ($this->ensurePhoneIsFree)($phone, 'owner.phone', $data['owner']['country_code']);

        return DB::transaction(function () use ($data, $phone, $createdBy) {
            $for = $data['for'];
            $status = $createdBy ? UserStatus::Active : UserStatus::Pending;
            $owner = User::create([
                'name' => $data['owner']['name'],
                'phone' => $phone,
                'country_code' => $data['owner']['country_code'],
                'whatsapp' => Phone::normalize($data['owner']['whatsapp'] ?? '', $data['owner']['country_code']) ?: null,
                'country_id' => $data['owner']['country_id'],
                'email' => $data['owner']['email'] ?? null,
                'gender' => $data['self']['gender'] ?? null,
                'password' => $data['owner']['password'],
                'status' => $status,
                'created_by' => $createdBy?->id,
            ]);

            if ($for !== 'child') {
                $owner->assignRole(Role::Student->value);
            }
            if ($for !== 'self') {
                $owner->assignRole(Role::Guardian->value);
            }

            $children = [];
            foreach ($data['children'] ?? [] as $child) {
                $kid = User::create([
                    'name' => $child['name'],
                    'phone' => $phone,
                    'country_code' => $owner->country_code,
                    'country_id' => $owner->country_id,   // children are not asked: they take the owner's
                    'student_number' => Codes::studentNumber(),
                    'gender' => $child['gender'],
                    'birth_date' => now()->subYears((int) $child['age'])->startOfYear(),
                    'password' => $owner->getAuthPassword(), // already hashed (the cast keeps it); one family password
                    'status' => $status,
                    'created_by' => $createdBy?->id,
                ]);
                $kid->assignRole(Role::Student->value);
                $owner->children()->attach($kid->id);
                $children[] = ['user_id' => $kid->id, 'student_number' => $kid->student_number] + $child;
            }

            return RegistrationRequest::create([
                'reference' => Codes::reference(RequestType::Student),
                'type' => RequestType::Student,
                'user_id' => $owner->id,
                'status' => $createdBy ? RequestStatus::Approved : RequestStatus::Pending,
                'reviewed_by' => $createdBy?->id,
                'reviewed_at' => $createdBy ? now() : null,
                'payload' => [
                    'for' => $for,
                    'owner' => Arr::except($data['owner'], ['password', 'password_confirmation']),
                    'self' => $data['self'] ?? null,
                    'children' => $children,
                ],
            ]);
        });
    }
}
