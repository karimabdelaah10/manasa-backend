<?php

namespace App\Actions\Users;

use App\Models\AuditLog;
use App\Models\Country;
use App\Models\User;

/** the teacher's country and hourly rate (the rate is in the currency of the country) */
class UpdateTeacher
{
    /** @param array{country_id?: int, hourly_rate?: mixed} $data only the keys present are changed */
    public function __invoke(User $teacher, User $by, array $data): User
    {
        $keys = ['country_id', 'hourly_rate'];
        $before = $teacher->only($keys) + ['currency' => $teacher->country?->currency_code];

        $changes = array_intersect_key($data, array_flip($keys));
        if (array_key_exists('hourly_rate', $changes) && $changes['hourly_rate'] === '') {
            $changes['hourly_rate'] = null;
        }
        $teacher->update($changes);
        $teacher->load('country');

        AuditLog::record($by, 'teacher.updated', $teacher, $before, $teacher->only($keys) + ['currency' => $teacher->country?->currency_code]);

        return $teacher;
    }
}
