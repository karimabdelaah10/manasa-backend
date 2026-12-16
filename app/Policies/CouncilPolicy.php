<?php

namespace App\Policies;

use App\Models\Council;
use App\Models\User;
use App\Support\Visibility;

/**
 * Councils: the super admin always; an admin only for the teachers he is responsible for right now.
 * Responsibility is not a column: it is the teacher's current admin_teacher_assignments row.
 */
class CouncilPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canUseDashboard();
    }

    /** create a council for this teacher */
    public function createFor(User $actor, User $teacher): bool
    {
        return $actor->isSuperAdmin()
            || ($actor->isAdmin() && $teacher->currentAdmin()?->is($actor) === true);
    }

    public function view(User $actor, Council $council): bool
    {
        return Visibility::councils($actor)->whereKey($council->getKey())->exists();
    }

    /** add students, edit slots, create / confirm batches, report and approve halaqas */
    public function manage(User $actor, Council $council): bool
    {
        return $this->createFor($actor, $council->teacher);
    }
}
