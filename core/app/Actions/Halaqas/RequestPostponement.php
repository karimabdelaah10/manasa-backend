<?php

namespace App\Actions\Halaqas;

use App\Enums\HalaqaStatus;
use App\Enums\PostponementStatus;
use App\Models\Alert;
use App\Models\Halaqa;
use App\Models\PostponementRequest;
use App\Models\User;
use App\Support\Alerts;
use App\Support\Zone;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The student (or his guardian) asks to postpone a halaqa, with a reason, before it starts.
 * The teacher is told; if nobody answers 2 hours before the start, EscalatePostponements brings in the admin.
 */
class RequestPostponement
{
    public function __invoke(Halaqa $halaqa, User $student, User $requestedBy, string $reason): PostponementRequest
    {
        return DB::transaction(function () use ($halaqa, $student, $requestedBy, $reason) {
            $halaqa = Halaqa::with('council.teacher')->whereKey($halaqa->id)->lockForUpdate()->firstOrFail();

            if (! $halaqa->council->students()->whereKey($student->id)->exists()) {
                throw ValidationException::withMessages(['student_id' => 'الطالب ده مش في المجلس.']);
            }
            if ($halaqa->status !== HalaqaStatus::Scheduled || ! $halaqa->scheduled_at->isFuture()) {
                throw ValidationException::withMessages(['halaqa' => 'التأجيل بيتطلب قبل ما الحلقة تبدأ بس.']);
            }
            $already = $halaqa->postponementRequests()->where('student_id', $student->id)
                ->whereIn('status', [PostponementStatus::Pending->value, PostponementStatus::Accepted->value])->exists();
            if ($already) {
                throw ValidationException::withMessages(['halaqa' => 'في طلب تأجيل لنفس الحلقة قبل كده.']);
            }

            $request = $halaqa->postponementRequests()->create([
                'student_id' => $student->id,
                'requested_by' => $requestedBy->id,
                'reason' => $reason,
                'status' => PostponementStatus::Pending,
            ]);

            $teacher = $halaqa->council->teacher;
            Alerts::send([$teacher], Alert::POSTPONEMENT_REQUESTED,
                'طلب تأجيل من '.$student->name.' لحلقة '.Zone::show($halaqa->scheduled_at, $teacher),
                'postponement', $request->id, $halaqa->council_id, "postponement:{$request->id}:requested");

            return $request;
        });
    }
}
