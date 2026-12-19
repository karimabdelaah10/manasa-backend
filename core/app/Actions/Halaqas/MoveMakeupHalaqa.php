<?php

namespace App\Actions\Halaqas;

use App\Enums\HalaqaStatus;
use App\Exceptions\TeacherTimeClash;
use App\Models\Alert;
use App\Models\AuditLog;
use App\Models\Halaqa;
use App\Models\User;
use App\Support\Alerts;
use App\Support\Zone;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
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
    public function __invoke(Halaqa $halaqa, User $by, CarbonInterface $at, bool $confirmClash = false): Halaqa
    {
        return DB::transaction(function () use ($halaqa, $by, $at, $confirmClash) {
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

            $clashes = $this->clashes($council->teacher_id, $at, ($makeup ?? $original)->duration_minutes, array_filter([$makeup?->id, $original?->id]));
            if ($clashes->isNotEmpty() && ! $confirmClash) {
                throw TeacherTimeClash::with($clashes);
            }
            $flag = $clashes->isNotEmpty() ? ['clash_confirmed' => true, 'clash_halaqa_ids' => $clashes->pluck('id')->all()] : [];

            if ($makeup) {
                $old = Zone::iso($makeup->scheduled_at);
                $makeup->update(['scheduled_at' => $at->copy()->utc()]);
                AuditLog::record($by, 'halaqa.makeup_moved', $makeup, ['scheduled_at' => $old], ['scheduled_at' => Zone::iso($at)] + $flag);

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
            ] + $flag);

            return $makeup;
        });
    }

    /**
     * The teacher's other halaqas (any council) that will happen or happened (scheduled or held; not cancelled, not held, postponed) and overlap [start, start + minutes).
     * $ignore: the make-up itself and the halaqa it replaces.
     *
     * @return Collection<int, Halaqa>
     */
    private function clashes(int $teacherId, CarbonInterface $start, int $minutes, array $ignore): Collection
    {
        $start = $start->copy()->utc();
        $end = $start->copy()->addMinutes($minutes);

        // starts before our end; the day before bounds the scan, the exact end of each one is checked below
        return Halaqa::with('council')
            ->whereHas('council', fn ($q) => $q->where('teacher_id', $teacherId))
            ->whereIn('status', [HalaqaStatus::Scheduled->value, HalaqaStatus::Held->value])
            ->whereNotIn('id', $ignore)
            ->where('scheduled_at', '<', $end->format('Y-m-d H:i:s'))
            ->where('scheduled_at', '>', $start->copy()->subDay()->format('Y-m-d H:i:s'))
            ->orderBy('scheduled_at')->get()
            ->filter(fn (Halaqa $h) => $h->scheduled_at->copy()->addMinutes($h->duration_minutes)->gt($start))
            ->values();
    }
}
