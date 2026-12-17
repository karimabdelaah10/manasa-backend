<?php

namespace App\Actions\Halaqas;

use App\Enums\AttendanceStatus;
use App\Enums\CouncilType;
use App\Enums\HalaqaStatus;
use App\Enums\PostponementStatus;
use App\Models\Alert;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Halaqa;
use App\Models\PostponementRequest;
use App\Models\User;
use App\Support\Alerts;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The teacher (before the halaqa starts) or the admin (any time) accepts or rejects a postponement request.
 *  - individual council, accepted: the halaqa is postponed and the decider sets the new date (a new halaqa, rescheduled_from_id);
 *    nothing is deducted and the teacher is not paid for it.
 *  - group council, accepted: the halaqa still counts for the others; the student is "excused", with no make-up.
 */
class DecidePostponement
{
    public function __invoke(PostponementRequest $request, User $by, bool $accept, ?CarbonInterface $newDate = null): PostponementRequest
    {
        return DB::transaction(function () use ($request, $by, $accept, $newDate) {
            $request = PostponementRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            $halaqa = Halaqa::with('council')->whereKey($request->halaqa_id)->lockForUpdate()->firstOrFail();
            $council = $halaqa->council;

            if ($request->status !== PostponementStatus::Pending) {
                throw ValidationException::withMessages(['request' => 'الطلب ده اتقرر فيه قبل كده.']);
            }
            // the teacher answers before the start; once it started only an admin decides
            $isTeacher = $by->id === $council->teacher_id;
            if ($isTeacher && ! $halaqa->scheduled_at->isFuture()) {
                throw ValidationException::withMessages(['request' => 'الحلقة بدأت. القرار عند الأدمن.']);
            }

            if ($accept) {
                $halaqa->assertNotLocked('request');      // accepting changes the halaqa's attendance
            }

            $before = ['status' => 'pending'];
            $request->fill(['status' => $accept ? PostponementStatus::Accepted : PostponementStatus::Rejected, 'decided_by' => $by->id, 'decided_at' => now()]);

            if ($accept && $council->type === CouncilType::Individual) {
                if (! $newDate || $newDate->lte(now())) {
                    throw ValidationException::withMessages(['new_scheduled_at' => 'حدد موعد جديد في المستقبل.']);
                }
                $new = Halaqa::create([
                    'council_id' => $halaqa->council_id,
                    'batch_id' => $halaqa->batch_id,
                    'scheduled_at' => $newDate,
                    'duration_minutes' => $halaqa->duration_minutes,
                    'status' => HalaqaStatus::Scheduled,
                    'rescheduled_from_id' => $halaqa->id,
                ]);
                $halaqa->update(['status' => HalaqaStatus::Postponed]);
                $request->new_halaqa_id = $new->id;
                Alerts::resolve('halaqa', $halaqa->id, [Alert::UNREPORTED]);
            } elseif ($accept) {
                // group: the halaqa goes on for the others; this student is excused, not deducted, no make-up
                Attendance::updateOrCreate(
                    ['halaqa_id' => $halaqa->id, 'student_id' => $request->student_id],
                    ['status' => AttendanceStatus::Excused, 'rating' => null, 'new_from_surah' => null, 'new_from_ayah' => null, 'new_to_surah' => null, 'new_to_ayah' => null,
                        'review_from_surah' => null, 'review_from_ayah' => null, 'review_to_surah' => null, 'review_to_ayah' => null],
                );
            }
            $request->save();

            // the request is answered: its alerts (for the teacher and the admins) are closed
            Alerts::resolve('postponement', $request->id);

            AuditLog::record($by, 'postponement.decided', $request, $before, [
                'status' => $request->status->value, 'new_halaqa_id' => $request->new_halaqa_id,
            ]);

            return $request->refresh();
        });
    }
}
