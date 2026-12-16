<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;
use App\Support\Visibility;

/**
 * One policy for the dashboard's people pages (teachers, students, admins).
 * The super admin may do everything; an admin only on his own teachers and the students he can see.
 */
class UserPolicy
{
    /* ---- lists and creation ---- */
    public function viewTeachers(User $actor): bool
    {
        return $actor->canUseDashboard();
    }

    public function viewStudents(User $actor): bool
    {
        return $actor->canUseDashboard();
    }

    public function createTeacher(User $actor): bool
    {
        return $actor->canUseDashboard();
    }

    public function createStudent(User $actor): bool
    {
        return $actor->canUseDashboard();
    }

    /** the admins pages, and everything that changes who supervises whom */
    public function manageAdmins(User $actor): bool
    {
        return $actor->isSuperAdmin();
    }

    /* ---- one teacher ---- */
    public function viewTeacher(User $actor, User $teacher): bool
    {
        return $teacher->hasRole(Role::Teacher->value) && Visibility::teachers($actor)->whereKey($teacher->getKey())->exists();
    }

    /** profile, country and hourly rate: the super admin or the teacher's responsible admin */
    public function updateTeacher(User $actor, User $teacher): bool
    {
        if (! $teacher->hasRole(Role::Teacher->value)) {
            return false;
        }

        return $actor->isSuperAdmin()
            || ($actor->isAdmin() && $teacher->currentAdmin()?->is($actor) === true);
    }

    public function setRate(User $actor, User $teacher): bool
    {
        return $this->updateTeacher($actor, $teacher);
    }

    /* ---- students ---- */
    public function viewStudent(User $actor, User $owner): bool
    {
        return Visibility::families($actor)->whereKey($owner->getKey())->exists();
    }

    /* ---- account status and password ---- */
    public function changeStatus(User $actor, User $target): bool
    {
        if ($actor->is($target) || $target->isSuperAdmin()) {
            return false;
        }
        if ($actor->isSuperAdmin()) {
            return true;
        }

        return ! $target->isAdmin() && Visibility::canSee($actor, $target);
    }

    /**
     * Resetting the password: the family password belongs to the account owner, so a child
     * account never gets its own (the owner's reset changes the whole family).
     */
    public function resetPassword(User $actor, User $target): bool
    {
        return $target->student_number === null && $this->changeStatus($actor, $target);
    }
}
