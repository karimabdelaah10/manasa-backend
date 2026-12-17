<?php

namespace App\Actions\Halaqas;

use App\Enums\HalaqaStatus;
use App\Enums\LedgerState;
use App\Enums\LedgerType;
use App\Models\AuditLog;
use App\Models\Halaqa;
use App\Models\TeacherLedgerEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Approves a reported halaqa: by an admin ($by) or automatically 48 hours after the report ($by = null).
 *
 * Approval is per student row (attendances.approved_at). A student with a pending postponement request waits alone:
 * his row is skipped, every other row is approved now. When the admin answers his request, the next approval
 * (the admin's click, or the 48h job) takes his row too, by the normal rules.
 *
 * Pay: a halaqa that was held pays the teacher once, scheduled duration x hourly rate, in the teacher's own currency,
 * even if students were absent. It is paid at the moment the halaqa is first approved for at least one student
 * (halaqas.approved_at is set then); later rows never pay again. A halaqa not held pays nothing.
 *
 * An automatic approval never forces anything: it quietly skips a halaqa whose teacher has no hourly rate
 * (or whose waiting students all have a pending request) and returns false.
 */
class ApproveHalaqa
{
    /** @return bool true when this call approved something (the halaqa, or at least one waiting student row) */
    public function __invoke(Halaqa $halaqa, ?User $by = null): bool
    {
        return DB::transaction(function () use ($halaqa, $by) {
            $halaqa = Halaqa::with('council.teacher.country')->whereKey($halaqa->id)->lockForUpdate()->firstOrFail();

            if ($halaqa->isLocked()) {
                if ($by) {
                    $halaqa->assertNotLocked();      // its pay is inside a settlement: refuse with the clear message
                }

                return false;
            }
            if ($halaqa->isFullyApproved()) {
                return false;      // idempotent: a second run (or a second click) changes nothing
            }
            $problem = $this->problem($halaqa);
            if ($problem) {
                if ($by) {
                    throw ValidationException::withMessages(['halaqa' => $problem]);
                }

                return false;
            }

            [$ids] = $this->plan($halaqa);
            $first = ! $halaqa->isApproved();
            $halaqa->attendances()->whereIn('student_id', $ids)->whereNull('approved_at')->update(['approved_at' => now(), 'updated_at' => now()]);

            if ($first) {
                $halaqa->update(['approved_at' => now(), 'approved_by' => $by?->id, 'auto_approved' => $by === null]);
                if ($halaqa->status === HalaqaStatus::Held) {
                    $this->pay($halaqa);
                }
            }

            $action = ($first ? 'halaqa.' : 'halaqa.waiting_rows_').($by ? 'approved' : 'auto_approved');
            AuditLog::record($by, $action, $halaqa, ['approved_at' => null], [
                'approved_at' => $halaqa->approved_at->toIso8601String(), 'students' => $ids,
            ]);

            return true;
        });
    }

    /** why this halaqa cannot be approved now (null: it can) */
    public function problem(Halaqa $halaqa): ?string
    {
        if (! in_array($halaqa->status, [HalaqaStatus::Held, HalaqaStatus::NotHeld], true) || ! $halaqa->isReported()) {
            return 'الحلقة دي لسه ماتقدملهاش تقرير.';
        }
        [, $blocked] = $this->plan($halaqa);
        if ($blocked) {
            return 'كل الطلاب اللي لسه مااتعتمدوش عندهم طلب تأجيل مستني قرار. اتخذ القرار الأول.';
        }
        if (! $halaqa->isApproved() && $halaqa->status === HalaqaStatus::Held && $halaqa->council->teacher->hourly_rate === null) {
            return 'سعر ساعة المعلم مش متحدد. حدده الأول عشان الأجر يتحسب.';
        }

        return null;
    }

    /**
     * Who can be approved now.
     * Held: the attendance rows nobody approved. Not held: there are no rows, so the council's students stand for them
     * (until the halaqa is approved). A student with a pending request is never in the list.
     *
     * @return array{0: array<int, int>, 1: bool}  [student ids to approve now, true when there are waiting students but all of them are pending]
     */
    private function plan(Halaqa $halaqa): array
    {
        $waiting = match (true) {
            $halaqa->status === HalaqaStatus::Held => $halaqa->attendances()->whereNull('approved_at')->pluck('student_id')->map(fn ($i) => (int) $i)->all(),
            $halaqa->isApproved() => [],
            default => $halaqa->council->students()->pluck('users.id')->map(fn ($i) => (int) $i)->all(),
        };
        $ids = array_values(array_diff($waiting, $halaqa->pendingStudentIds()));

        return [$ids, $waiting !== [] && $ids === []];
    }

    private function pay(Halaqa $halaqa): void
    {
        if (TeacherLedgerEntry::where('halaqa_id', $halaqa->id)->where('type', LedgerType::Halaqa->value)->exists()) {
            return;
        }
        $teacher = $halaqa->council->teacher;

        TeacherLedgerEntry::create([
            'teacher_id' => $teacher->id,
            'type' => LedgerType::Halaqa,
            'amount' => round($halaqa->duration_minutes / 60 * (float) $teacher->hourly_rate, 2),
            'currency' => $teacher->country?->currency_code,      // the teacher's country at this moment
            'minutes' => $halaqa->duration_minutes,
            'state' => LedgerState::Current,
            'halaqa_id' => $halaqa->id,
        ]);
    }
}
