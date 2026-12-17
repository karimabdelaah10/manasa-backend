<?php

namespace App\Exceptions;

use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** the teacher already has another halaqa in the time window of a make-up the admin is moving (brief 100) */
class TeacherTimeClash extends ValidationException
{
    /** @var Collection<int, \App\Models\Halaqa> */
    public Collection $clashes;

    public static function with(Collection $clashes): self
    {
        $e = static::withMessages(['makeup_at' => 'المعلم عنده حلقة تانية في نفس الوقت. راجع التعارض وأكّد لو عايز تكمّل.']);
        $e->clashes = $clashes;

        return $e;
    }
}
