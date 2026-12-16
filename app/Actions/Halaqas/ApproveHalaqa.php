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
 * A halaqa that was held pays the teacher: scheduled duration x hourly rate, in the teacher's own currency,
 * even if the students were absent without an accepted excuse.
 *
 * An automatic approval never forces anything: it quietly skips a halaqa that has a pending postponement request,
 * or whose teacher has no hourly rate, and returns false (the admin sees it in his queue).
 */
class ApproveHalaqa
{
    public function __invoke(Halaqa $halaqa, ?User $by = null): bool
    {
        return DB::transaction(function () use ($halaqa, $by) {
            $halaqa = Halaqa::with('council.teacher')->whereKey($halaqa->id)->lockForUpdate()->firstOrFail();

            if ($halaqa->isApproved()) {
                return false;      // idempotent: a second run (or a second click) changes nothing
            }
            $problem = $this->problem($halaqa);
            if ($problem) {
                if ($by) {
                    throw ValidationException::withMessages(['halaqa' => $problem]);
                }

                return false;
            }

            $halaqa->update(['approved_at' => now(), 'approved_by' => $by?->id, 'auto_approved' => $by === null]);

            if ($halaqa->status === HalaqaStatus::Held) {
                $this->pay($halaqa);
            }

            AuditLog::record($by, $by ? 'halaqa.approved' : 'halaqa.auto_approved', $halaqa, ['approved_at' => null], ['approved_at' => $halaqa->approved_at->toIso8601String()]);

            return true;
        });
    }

    /** why this halaqa cannot be approved now (null: it can) */
    public function problem(Halaqa $halaqa): ?string
    {
        if (! in_array($halaqa->status, [HalaqaStatus::Held, HalaqaStatus::NotHeld], true) || ! $halaqa->isReported()) {
            return 'الحلقة دي لسه ماتقدملهاش تقرير.';
        }
        if ($halaqa->hasPendingPostponement()) {
            return 'في طلب تأجيل مستني قرار. اتخذ القرار الأول.';
        }
        if ($halaqa->status === HalaqaStatus::Held && $halaqa->council->teacher->hourly_rate === null) {
            return 'سعر ساعة المعلم مش متحدد. حدده الأول عشان الأجر يتحسب.';
        }

        return null;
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
            'minutes' => $halaqa->duration_minutes,
            'state' => LedgerState::Current,
            'halaqa_id' => $halaqa->id,
        ]);
    }
}
