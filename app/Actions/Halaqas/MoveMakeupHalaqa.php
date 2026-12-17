<?php

namespace App\Actions\Halaqas;

use App\Enums\HalaqaStatus;
use App\Models\Alert;
use App\Models\AuditLog;
use App\Models\Halaqa;
use App\Models\User;
use App\Support\Alerts;
use App\Support\Zone;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The admin chooses the date and time of a make-up halaqa (brief 099).
 *
 * $halaqa is either the make-up itself, or the halaqa that was not held:
 *  - a live make-up that is still scheduled and not reported -> it moves to $at;
 *  - a make-up that was blocked (it would fall after the council ends) -> it is created at $at.
 * $at must be in the future and on or before the council's end date (a day, in the teacher's zone).
 */
class MoveMakeupHalaqa
{
    public function __invoke(Halaqa $halaqa, User $by, CarbonInterface $at): Halaqa
    {
        return DB::transaction(function () use ($halaqa, $by, $at) {
            $halaqa = Halaqa::with('council.teacher.country')->whereKey($halaqa->id)->lockForUpdate()->firstOrFail();
            $council = $halaqa->council;

            $original = $halaqa->is_makeup ? $halaqa->makeupOf()->first() : $halaqa;
            $makeup = $halaqa->is_makeup ? $halaqa : $halaqa->makeup()->first();

            if (! $makeup && ! ($original && $original->status === HalaqaStatus::NotHeld && $original->not_held_reason?->givesMakeup())) {
                throw ValidationException::withMessages(['makeup_at' => 'الحلقة دي مفيهاش حلقة تعويض.']);
            }
            if ($makeup && ($makeup->status !== HalaqaStatus::Scheduled || $makeup->isReported())) {
                throw ValidationException::withMessages(['makeup_at' => 'حلقة التعويض اتسجلت أو اتغيرت حالتها، ومينفعش يتغير ميعادها.']);
            }
            if ($at->lte(now())) {
                throw ValidationException::withMessages(['makeup_at' => 'موعد التعويض لازم يكون في المستقبل.']);
            }
            $zone = Zone::of($council->teacher);
            if ($council->ends_at && $at->copy()->setTimezone($zone)->toDateString() > $council->ends_at->toDateString()) {
                throw ValidationException::withMessages(['makeup_at' => 'مفيش مكان لحلقة تعويض بعد تاريخ نهاية المجلس ('.$council->ends_at->toDateString().').']);
            }

            if ($makeup) {
                $old = Zone::iso($makeup->scheduled_at);
                $makeup->update(['scheduled_at' => $at->copy()->utc()]);
                AuditLog::record($by, 'halaqa.makeup_moved', $makeup, ['scheduled_at' => $old], ['scheduled_at' => Zone::iso($at)]);

                return $makeup->refresh();
            }

            // blocked: the admin gives the date himself
            $makeup = Halaqa::create([
                'council_id' => $original->council_id,
                'batch_id' => $original->batch_id,
                'scheduled_at' => $at->copy()->utc(),
                'duration_minutes' => $original->duration_minutes,
                'status' => HalaqaStatus::Scheduled,
                'is_makeup' => true,
                'makeup_of_id' => $original->id,
            ]);
            Alerts::resolve('halaqa', $original->id, [Alert::MAKEUP_BLOCKED]);
            AuditLog::record($by, 'halaqa.makeup_created', $original, ['makeup_halaqa_id' => null], [
                'not_held_reason' => $original->not_held_reason->value, 'makeup_halaqa_id' => $makeup->id, 'makeup_at' => Zone::iso($at), 'chosen_by_admin' => true,
            ]);

            return $makeup;
        });
    }
}
