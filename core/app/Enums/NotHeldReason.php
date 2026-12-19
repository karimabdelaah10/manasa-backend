<?php

namespace App\Enums;

/** why a halaqa was not held (brief 098): decides if the student gets a make-up halaqa */
enum NotHeldReason: string
{
    case Teacher = 'teacher';
    case Academy = 'academy';
    case Student = 'student';

    public function label(): string
    {
        return match ($this) {
            self::Teacher => 'المعلم اعتذر / غاب',
            self::Academy => 'مشكلة من الأكاديمية (تقنية أو غيره)',
            self::Student => 'الطالب غاب من غير ما يطلب تأجيل',
        };
    }

    /** teacher and academy: the student keeps his full count, so a make-up halaqa is created */
    public function givesMakeup(): bool
    {
        return $this !== self::Student;
    }
}
