<?php

namespace App\Actions\Users;

use App\Actions\Registration\EnsurePhoneIsFree;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\AdminTeacherAssignment;
use App\Models\AuditLog;
use App\Models\Country;
use App\Models\User;
use App\Support\GeneratedPassword;
use App\Support\Phone;
use App\Support\UserSnapshot;
use Illuminate\Support\Facades\DB;

/**
 * Makes a teacher or an admin from the dashboard: active at once, with a generated password.
 * The plain password is returned to the caller to show once; only its hash is stored.
 */
class CreateAccount
{
    public function __construct(private EnsurePhoneIsFree $ensurePhoneIsFree) {}

    /**
     * @param  array{name: string, phone: string, country_id: int, gender?: ?string, email?: ?string, hourly_rate?: mixed}  $data
     * @param  ?User  $responsibleAdmin  teachers only: the admin who becomes responsible for the new teacher
     * @return array{0: User, 1: string}  the new account and its plain password
     */
    public function __invoke(Role $role, array $data, User $by, ?User $responsibleAdmin = null): array
    {
        $country = Country::findOrFail($data['country_id']);
        $phone = Phone::normalize($data['phone'], $country->phone_code);
        ($this->ensurePhoneIsFree)($phone, 'phone', $country->phone_code);
        $password = GeneratedPassword::make();

        $user = DB::transaction(function () use ($role, $data, $by, $responsibleAdmin, $phone, $country, $password) {
            $user = User::create([
                'name' => $data['name'],
                'phone' => $phone,
                'country_code' => $country->phone_code,
                'country_id' => $country->id,
                'gender' => $data['gender'] ?? null,
                'email' => $data['email'] ?? null,
                'hourly_rate' => $role === Role::Teacher ? ($data['hourly_rate'] ?? null) : null,
                'status' => UserStatus::Active,
                'created_by' => $by->id,
                'password' => $password,
            ]);
            $user->assignRole($role->value);

            if ($role === Role::Teacher && $responsibleAdmin) {
                AdminTeacherAssignment::create([
                    'admin_id' => $responsibleAdmin->id, 'teacher_id' => $user->id,
                    'starts_at' => now(), 'assigned_by' => $by->id,
                ]);
            }

            AuditLog::record($by, $role->value.'.created', $user, null, UserSnapshot::of($user) + [
                'responsible_admin_id' => $responsibleAdmin?->id,
            ]);

            return $user;
        });

        return [$user, $password];
    }
}
