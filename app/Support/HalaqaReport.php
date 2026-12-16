<?php

namespace App\Support;

use App\Enums\NotHeldReason;
use App\Enums\Rating;
use App\Models\Attendance;
use App\Models\Halaqa;
use App\Models\User;
use Illuminate\Validation\Rule;

/** the shape of a halaqa report, shared by the dashboard forms and the teacher API */
class HalaqaReport
{
    public const NEW = ['new_from_surah', 'new_from_ayah', 'new_to_surah', 'new_to_ayah'];

    public const REVIEW = ['review_from_surah', 'review_from_ayah', 'review_to_surah', 'review_to_ayah'];

    public static function rules(): array
    {
        $rules = [
            'held' => ['required', 'boolean'],
            'not_held_reason' => ['required_if:held,false,0', 'nullable', Rule::in(array_column(NotHeldReason::cases(), 'value'))],
            'students' => ['required_if:held,true,1', 'array'],
            'students.*.student_id' => ['required', 'integer', 'distinct'],
            'students.*.status' => ['required', Rule::in(['present', 'absent', 'excused'])],
            'students.*.rating' => ['nullable', Rule::in(array_column(Rating::cases(), 'value'))],
            'students.*.note' => ['nullable', 'string', 'max:1000'],
        ];
        foreach (array_merge(self::NEW, self::REVIEW) as $f) {
            $rules["students.*.$f"] = ['nullable', 'integer', str_ends_with($f, 'surah') ? 'between:1,114' : 'between:1,286'];
        }

        return $rules;
    }

    public static function attributes(): array
    {
        return ['held' => 'اتعملت ولا لأ', 'not_held_reason' => 'سبب إن الحلقة ماتعملتش', 'students' => 'الطلاب', 'students.*.status' => 'الحضور', 'students.*.rating' => 'التقييم', 'students.*.note' => 'الملاحظة'];
    }

    /** what the report says, for audit rows and for comparing before/after */
    public static function snapshot(Halaqa $halaqa): array
    {
        return [
            'status' => $halaqa->status->value,
            'not_held_reason' => $halaqa->not_held_reason?->value,
            'reported_at' => $halaqa->reported_at?->toIso8601String(),
            'approved_at' => $halaqa->approved_at?->toIso8601String(),
            'attendances' => $halaqa->attendances()->orderBy('student_id')->get()->map(fn (Attendance $a) => [
                'student_id' => $a->student_id,
                'status' => $a->status->value,
                'new' => [$a->new_from_surah, $a->new_from_ayah, $a->new_to_surah, $a->new_to_ayah],
                'review' => [$a->review_from_surah, $a->review_from_ayah, $a->review_to_surah, $a->review_to_ayah],
                'rating' => $a->rating?->value,
                'note' => $a->note,
            ])->all(),
        ];
    }

    /**
     * Where the student last stopped: the end of his latest reported new memorization / review
     * (any council). The "from" fields of the next report are pre-filled with it; the teacher may change them.
     *
     * @return array{new: ?array{surah: int, ayah: int}, review: ?array{surah: int, ayah: int}}
     */
    public static function lastStop(User $student, ?Halaqa $before = null): array
    {
        $latest = fn (string $surah, string $ayah) => Attendance::query()
            ->where('attendances.student_id', $student->id)->where('attendances.status', 'present')->whereNotNull("attendances.$surah")
            ->join('halaqas', 'halaqas.id', '=', 'attendances.halaqa_id')
            ->when($before, fn ($q) => $q->where('halaqas.scheduled_at', '<', $before->getRawOriginal('scheduled_at')))
            ->orderByDesc('halaqas.scheduled_at')->first(["attendances.$surah", "attendances.$ayah"]);

        $new = $latest('new_to_surah', 'new_to_ayah');
        $review = $latest('review_to_surah', 'review_to_ayah');

        return [
            'new' => $new ? ['surah' => (int) $new->new_to_surah, 'ayah' => (int) $new->new_to_ayah] : null,
            'review' => $review ? ['surah' => (int) $review->review_to_surah, 'ayah' => (int) $review->review_to_ayah] : null,
        ];
    }
}
