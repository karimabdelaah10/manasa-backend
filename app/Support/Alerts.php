<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\Alert;
use App\Models\Council;
use App\Models\User;
use Illuminate\Support\Collection;

/** creating and closing alerts. Creating is idempotent: the same event never alerts the same person twice. */
class Alerts
{
    /** the admin responsible for the council's teacher, plus every super admin */
    public static function adminsOf(Council $council): Collection
    {
        $council->loadMissing('teacher');
        $supers = User::role(Role::SuperAdmin->value)->where('status', 'active')->get();
        $admin = $council->teacher?->currentAdmin();

        return $supers->when($admin, fn ($c) => $c->push($admin))->unique('id')->values();
    }

    /**
     * @param  iterable<User>  $recipients
     * @return int how many alerts were really created (0 when they already existed)
     */
    public static function send(iterable $recipients, string $type, string $subject, string $subjectType, int $subjectId, int $councilId, string $key): int
    {
        $created = 0;
        foreach ($recipients as $user) {
            $created += Alert::query()->insertOrIgnore([[
                'user_id' => $user->id, 'type' => $type, 'subject' => $subject, 'subject_type' => $subjectType,
                'subject_id' => $subjectId, 'council_id' => $councilId, 'dedupe_key' => $key,
                'created_at' => now(), 'updated_at' => now(),
            ]]);
        }

        return $created;
    }

    /** the cause is dealt with: close the open alerts about this record (optionally only some types) */
    public static function resolve(string $subjectType, int $subjectId, ?array $types = null): void
    {
        Alert::query()->where('subject_type', $subjectType)->where('subject_id', $subjectId)->whereNull('resolved_at')
            ->when($types, fn ($q) => $q->whereIn('type', $types))
            ->update(['resolved_at' => now(), 'updated_at' => now()]);
    }
}
