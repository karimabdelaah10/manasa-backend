<?php

namespace App\Support;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\AdminTeacherAssignment;
use App\Models\Council;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Who the signed-in dashboard user may see.
 *  - super admin: everyone
 *  - admin: the teachers currently assigned to him, the students in those teachers' councils,
 *    and students who are not in any council yet (so he can place them)
 * Controllers look records up through these builders, so anyone outside them is a 404.
 */
class Visibility
{
    /** ids of the teachers an admin is responsible for right now (a subquery, not loaded) */
    public static function myTeacherIds(User $admin): Builder|\Illuminate\Database\Query\Builder
    {
        return AdminTeacherAssignment::query()
            ->where('admin_id', $admin->getKey())
            ->whereNull('ends_at')
            ->select('teacher_id');
    }

    public static function teachers(User $actor): Builder
    {
        $q = User::query()->role(Role::Teacher->value)->where('users.status', '!=', UserStatus::Rejected->value);

        return $actor->isSuperAdmin() ? $q : $q->whereIn('users.id', self::myTeacherIds($actor));
    }

    /** councils: the super admin sees all; an admin only those of the teachers he is responsible for now */
    public static function councils(User $actor): Builder
    {
        $q = Council::query();

        return $actor->isSuperAdmin() ? $q : $q->whereIn('councils.teacher_id', self::myTeacherIds($actor));
    }

    /** student accounts: account owners who study, and children */
    public static function students(User $actor): Builder
    {
        $q = User::query()->role(Role::Student->value)->where('users.status', '!=', UserStatus::Rejected->value);
        if ($actor->isSuperAdmin()) {
            return $q;
        }

        $inMyCouncils = DB::table('council_student')
            ->join('councils', 'councils.id', '=', 'council_student.council_id')
            ->whereIn('councils.teacher_id', self::myTeacherIds($actor))
            ->select('council_student.student_id');
        $inAnyCouncil = DB::table('council_student')->select('council_student.student_id');

        return $q->where(fn ($w) => $w->whereIn('users.id', $inMyCouncils)->orWhereNotIn('users.id', $inAnyCouncil));
    }

    /** account owners (student_number is null) that have at least one visible student in their family */
    public static function families(User $actor): Builder
    {
        $q = User::query()
            ->whereNull('users.student_number')
            ->where('users.status', '!=', UserStatus::Rejected->value)
            ->whereHas('roles', fn ($r) => $r->whereIn('name', [Role::Student->value, Role::Guardian->value]));
        if ($actor->isSuperAdmin()) {
            return $q;
        }

        $visible = self::students($actor)->select('users.id');
        $ofVisibleChildren = DB::table('guardian_student')->whereIn('student_id', clone $visible)->select('guardian_id');

        return $q->where(fn ($w) => $w->whereIn('users.id', clone $visible)->orWhereIn('users.id', $ofVisibleChildren));
    }

    /** the children of one family the actor may see */
    public static function visibleChildren(User $actor, User $owner)
    {
        return self::students($actor)->whereIn('users.id', $owner->children()->pluck('users.id'))->orderBy('users.id')->get();
    }

    public static function canSee(User $actor, User $target): bool
    {
        if ($actor->isSuperAdmin()) {
            return true;
        }

        return self::teachers($actor)->whereKey($target->getKey())->exists()
            || self::students($actor)->whereKey($target->getKey())->exists()
            || self::families($actor)->whereKey($target->getKey())->exists();
    }
}
