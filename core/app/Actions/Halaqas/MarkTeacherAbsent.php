<?php

namespace App\Actions\Halaqas;

use App\Enums\HalaqaStatus;
use App\Enums\NotHeldReason;
use App\Models\AuditLog;
use App\Models\Halaqa;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The teacher did not come (brief 099). The halaqa is marked not held with reason "teacher": the same path as the
 * teacher's own report, so SyncMakeupHalaqa creates the make-up (it pays nothing, nothing is deducted from the batch).
 * If the admin gives a date, the make-up is moved there (or created there when it was blocked by the council end date).
 */
class MarkTeacherAbsent
{
    public function __construct(private ReportHalaqa $report, private MoveMakeupHalaqa $move, private ApproveHalaqa $approve) {}

    /**
     * The admin's own record is approved at once (brief 100), by the same ApproveHalaqa path as «اعتمد»: a student with
     * a pending postponement request waits alone. If approval is refused, everything here is rolled back.
     *
     * @return Halaqa|null the make-up, or null when none exists (blocked by the council end date and no date was given)
     */
    public function __invoke(Halaqa $halaqa, User $by, ?CarbonInterface $makeupAt = null, bool $confirmClash = false): ?Halaqa
    {
        return DB::transaction(function () use ($halaqa, $by, $makeupAt, $confirmClash) {
            $halaqa = Halaqa::whereKey($halaqa->id)->lockForUpdate()->firstOrFail();

            if ($halaqa->status !== HalaqaStatus::Scheduled || $halaqa->isReported()) {
                throw ValidationException::withMessages(['halaqa' => 'الحلقة دي اتسجلت أو اتغيرت حالتها قبل كده.']);
            }
            if ($makeupAt && $makeupAt->lte(now())) {
                throw ValidationException::withMessages(['makeup_at' => 'موعد التعويض لازم يكون في المستقبل.']);
            }

            $halaqa = ($this->report)($halaqa, $by, false, [], NotHeldReason::Teacher);
            AuditLog::record($by, 'halaqa.teacher_absent', $halaqa, ['status' => 'scheduled'], ['status' => 'not_held', 'not_held_reason' => 'teacher']);

            $makeup = $makeupAt ? ($this->move)($halaqa, $by, $makeupAt, $confirmClash) : $halaqa->makeup()->first();

            ($this->approve)($halaqa, $by);      // refuses with a message: the whole transaction rolls back

            return $makeup;
        });
    }
}
