<?php

namespace App\Policies;

use App\Models\Halaqa;
use App\Models\User;

/**
 * Halaqas: three kinds of people.
 *  - manage: the super admin, or the admin responsible for the council's teacher (approve, record, edit, mark absent, decide)
 *  - teach: the council's own teacher (report, answer requests)
 *  - attend: a student of the council, or the guardian of one (see reports of their own kids, ask to postpone)
 */
class HalaqaPolicy
{
    public function manage(User $actor, Halaqa $halaqa): bool
    {
        return $actor->can('manage', $halaqa->council);
    }

    public function teach(User $actor, Halaqa $halaqa): bool
    {
        return $actor->isActive() && $halaqa->council->teacher_id === $actor->id;
    }

    /** the student ids among his own (and his children's) that are in this halaqa's council */
    public function attend(User $actor, Halaqa $halaqa): bool
    {
        return $this->myStudentIds($actor, $halaqa)->isNotEmpty();
    }

    /** @return \Illuminate\Support\Collection<int, int> */
    public function myStudentIds(User $actor, Halaqa $halaqa)
    {
        $mine = $actor->children()->pluck('users.id')->push($actor->id);

        return $halaqa->council->students()->whereIn('users.id', $mine)->pluck('users.id');
    }
}
