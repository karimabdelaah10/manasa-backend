<?php

namespace App\Actions\Halaqas;

use App\Enums\HalaqaStatus;
use App\Enums\Role;
use App\Models\Alert;
use App\Models\AuditLog;
use App\Models\Halaqa;
use App\Models\User;
use App\Support\Alerts;
use App\Support\Zone;
use Illuminate\Validation\ValidationException;

/**
 * Makes the make-up halaqa match the reason a halaqa was not held (brief 098). Call it inside the caller's
 * transaction, with the halaqa locked and its status / reason already saved.
 *
 *  - not held, reason teacher or academy -> one make-up at the end of the same batch: the original's weekday and
 *    local time, on the first such day after the batch's current last halaqa. Same teacher and students (same council).
 *    If that day is after the council's end date nothing is created and the responsible admin gets an alert.
 *  - anything else (held again, reason student) -> a make-up that was not held yet is cancelled;
 *    one that was already reported is never touched: the change is refused.
 * Running it twice changes nothing twice.
 */
class SyncMakeupHalaqa
{
    public function __invoke(Halaqa $halaqa, ?User $by): ?Halaqa
    {
        $wanted = $halaqa->status === HalaqaStatus::NotHeld && $halaqa->not_held_reason?->givesMakeup();
        $live = $halaqa->makeup()->first();

        if (! $wanted) {
            Alerts::resolve('halaqa', $halaqa->id, [Alert::MAKEUP_BLOCKED]);
            if ($live) {
                $this->cancel($live, $halaqa, $by);
            }

            return null;
        }

        return $live ?? $this->create($halaqa, $by);
    }

    private function cancel(Halaqa $makeup, Halaqa $halaqa, ?User $by): void
    {
        if ($makeup->status !== HalaqaStatus::Scheduled || $makeup->isReported()) {
            throw ValidationException::withMessages(['not_held_reason' => 'حلقة التعويض اتسجلت بالفعل، ومينفعش نلغيها. التغيير ده مرفوض.']);
        }
        $makeup->update(['status' => HalaqaStatus::Cancelled]);
        AuditLog::record($by, 'halaqa.makeup_cancelled', $halaqa, ['makeup_halaqa_id' => $makeup->id], ['makeup_halaqa_id' => null]);
    }

    private function create(Halaqa $halaqa, ?User $by): ?Halaqa
    {
        $council = $halaqa->council()->with('teacher.country')->first();
        $zone = Zone::of($council->teacher);

        $last = Halaqa::query()->where('status', '!=', HalaqaStatus::Cancelled->value)
            ->when($halaqa->batch_id, fn ($q) => $q->where('batch_id', $halaqa->batch_id), fn ($q) => $q->where('council_id', $halaqa->council_id))
            ->max('scheduled_at');
        $lastDay = Zone::fromDb($last ?? $halaqa->getRawOriginal('scheduled_at'))->setTimezone($zone)->startOfDay();

        // same weekday and wall-clock time as the original, in the teacher's zone
        $original = $halaqa->scheduled_at->copy()->setTimezone($zone);
        $day = $lastDay->copy()->addDay();
        while ($day->dayOfWeek !== $original->dayOfWeek) {
            $day->addDay();
        }
        $at = Zone::toUtc($day->toDateString(), $original->format('H:i'), $zone);

        if ($council->ends_at && $day->toDateString() > $council->ends_at->toDateString()) {
            $this->blocked($halaqa, $council, $at, $by);

            return null;
        }

        $makeup = Halaqa::create([
            'council_id' => $halaqa->council_id,
            'batch_id' => $halaqa->batch_id,
            'scheduled_at' => $at,
            'duration_minutes' => $halaqa->duration_minutes,
            'status' => HalaqaStatus::Scheduled,
            'is_makeup' => true,
            'makeup_of_id' => $halaqa->id,
        ]);
        Alerts::resolve('halaqa', $halaqa->id, [Alert::MAKEUP_BLOCKED]);
        AuditLog::record($by, 'halaqa.makeup_created', $halaqa, ['makeup_halaqa_id' => null], [
            'not_held_reason' => $halaqa->not_held_reason->value, 'makeup_halaqa_id' => $makeup->id, 'makeup_at' => Zone::iso($at),
        ]);

        return $makeup;
    }

    /** the make-up would fall after the council ends: no halaqa, the responsible admin is told */
    private function blocked(Halaqa $halaqa, $council, $at, ?User $by): void
    {
        $admin = $council->responsibleAdmin();
        $recipients = $admin ? [$admin] : User::role(Role::SuperAdmin->value)->where('status', 'active')->get();      // no admin on the teacher: the super admins

        Alerts::send($recipients, Alert::MAKEUP_BLOCKED,
            'مفيش مكان لحلقة تعويض بعد تاريخ نهاية المجلس: '.$council->displayName().' · الحلقة '.Zone::show($halaqa->scheduled_at, $council->teacher),
            'halaqa', $halaqa->id, $council->id, "halaqa:{$halaqa->id}:makeup_blocked");
        AuditLog::record($by, 'halaqa.makeup_blocked', $halaqa, null, [
            'not_held_reason' => $halaqa->not_held_reason->value, 'would_be_at' => Zone::iso($at), 'council_ends_at' => $council->ends_at->toDateString(),
        ]);
    }
}
