<?php

namespace App\Actions\Councils;

use App\Enums\BatchStatus;
use App\Enums\HalaqaStatus;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Council;
use App\Models\Halaqa;
use App\Models\User;
use App\Support\Zone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Confirms a pending batch and generates its halaqas at once, on the council's weekly slots.
 * The slots are the teacher's wall-clock times; the halaqas are stored in UTC.
 * New dates start the day after the council's last scheduled halaqa (the council's start date for the first batch).
 */
class ConfirmBatch
{
    public function __invoke(Batch $batch, User $by): Batch
    {
        return DB::transaction(function () use ($batch, $by) {
            // one council, one confirmation at a time: dates continue from the previous batch, and a double click does nothing twice
            $council = Council::with('teacher.country')->whereKey($batch->council_id)->lockForUpdate()->firstOrFail();
            $batch = Batch::whereKey($batch->id)->lockForUpdate()->firstOrFail();

            if ($batch->status !== BatchStatus::Pending) {
                throw ValidationException::withMessages(['batch' => 'الدفعة دي اتأكدت قبل كده.']);
            }
            if (empty($council->weekly_slots)) {
                throw ValidationException::withMessages(['batch' => 'المجلس مالوش مواعيد أسبوعية.']);
            }

            $rows = $this->generate($council, $batch);

            Halaqa::insert($rows);
            $batch->update(['status' => BatchStatus::Confirmed, 'confirmed_by' => $by->id, 'confirmed_at' => now()]);

            AuditLog::record($by, 'batch.confirmed', $batch, ['status' => 'pending'], [
                'status' => 'confirmed',
                'halaqas' => count($rows),
                'first' => $rows[0]['scheduled_at'],
                'last' => end($rows)['scheduled_at'],
            ]);

            return $batch;
        });
    }

    /** @return array<int, array<string, mixed>> halaqa rows, ready for insert (times are UTC strings) */
    private function generate(Council $council, Batch $batch): array
    {
        $zone = Zone::of($council->teacher);

        // the last halaqa that belongs to the schedule (make-ups and re-dated halaqas do not push the next batch)
        $last = $council->halaqas()->where('is_makeup', false)->whereNull('rescheduled_from_id')
            ->where('status', '!=', HalaqaStatus::Cancelled->value)->max('scheduled_at');

        $day = $last
            ? Carbon::createFromFormat('Y-m-d H:i:s', $last, 'UTC')->setTimezone($zone)->startOfDay()->addDay()
            : Carbon::parse($council->starts_at->toDateString(), $zone)->startOfDay();

        $byDay = collect($council->weekly_slots)->groupBy('day');
        $now = now()->utc()->format('Y-m-d H:i:s');
        $rows = [];

        for ($guard = 0; count($rows) < $batch->sessions_count && $guard < 3000; $guard++, $day = $day->copy()->addDay()) {
            foreach ($byDay->get($day->dayOfWeek, []) as $slot) {
                if (count($rows) >= $batch->sessions_count) {
                    break;
                }
                $rows[] = [
                    'council_id' => $council->id,
                    'batch_id' => $batch->id,
                    'scheduled_at' => Zone::toUtc($day->toDateString(), $slot['time'], $zone)->format('Y-m-d H:i:s'),
                    'duration_minutes' => $slot['duration'],
                    'status' => HalaqaStatus::Scheduled->value,
                    'is_makeup' => false,
                    'auto_approved' => false,
                    'locked' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        return $rows;
    }
}
