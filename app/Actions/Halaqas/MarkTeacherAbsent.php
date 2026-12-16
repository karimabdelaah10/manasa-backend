<?php

namespace App\Actions\Halaqas;

use App\Enums\HalaqaStatus;
use App\Models\Alert;
use App\Models\AuditLog;
use App\Models\Halaqa;
use App\Models\User;
use App\Support\Alerts;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The teacher did not come. The halaqa pays nothing and is not deducted from the batch;
 * a make-up halaqa (same batch, same length) is scheduled at the date the admin gives.
 */
class MarkTeacherAbsent
{
    public function __invoke(Halaqa $halaqa, User $by, CarbonInterface $makeupAt): Halaqa
    {
        return DB::transaction(function () use ($halaqa, $by, $makeupAt) {
            $halaqa = Halaqa::whereKey($halaqa->id)->lockForUpdate()->firstOrFail();

            if ($halaqa->status !== HalaqaStatus::Scheduled || $halaqa->isReported()) {
                throw ValidationException::withMessages(['halaqa' => 'الحلقة دي اتسجلت أو اتغيرت حالتها قبل كده.']);
            }
            if ($halaqa->scheduled_at->isFuture()) {
                throw ValidationException::withMessages(['halaqa' => 'الحلقة لسه ماجاش معادها.']);
            }
            if ($makeupAt->lte(now())) {
                throw ValidationException::withMessages(['makeup_at' => 'موعد التعويض لازم يكون في المستقبل.']);
            }

            $makeup = Halaqa::create([
                'council_id' => $halaqa->council_id,
                'batch_id' => $halaqa->batch_id,
                'scheduled_at' => $makeupAt,
                'duration_minutes' => $halaqa->duration_minutes,
                'status' => HalaqaStatus::Scheduled,
                'is_makeup' => true,
                'rescheduled_from_id' => $halaqa->id,
            ]);

            // nothing to pay and nothing to deduct, so there is nothing left to approve: it is closed by the admin
            $halaqa->update(['status' => HalaqaStatus::TeacherAbsent, 'approved_at' => now(), 'approved_by' => $by->id, 'auto_approved' => false]);

            Alerts::resolve('halaqa', $halaqa->id, [Alert::UNREPORTED]);
            AuditLog::record($by, 'halaqa.teacher_absent', $halaqa, ['status' => 'scheduled'], [
                'status' => 'teacher_absent', 'makeup_halaqa_id' => $makeup->id, 'makeup_at' => $makeup->scheduled_at->toIso8601String(),
            ]);

            return $makeup;
        });
    }
}
