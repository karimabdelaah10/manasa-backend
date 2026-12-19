<?php

namespace App\Actions\Halaqas;

use App\Enums\BatchStatus;
use App\Models\Alert;
use App\Models\Batch;
use App\Support\Alerts;

/**
 * Scheduled job: when a council's batch has 2 halaqas left (or fewer), the admin, the super admins and the teacher
 * are told a new batch is needed. Once per batch (batches.renewal_alerted_at). A council that already has a newer
 * batch (pending or confirmed) is not nagged.
 */
class RenewalAlerts
{
    public const LEFT = 2;

    /** @return int how many batches were alerted by this run */
    public function __invoke(): int
    {
        $alerted = 0;

        Batch::query()->with('council.teacher')
            ->whereIn('status', [BatchStatus::Confirmed->value, BatchStatus::Finished->value])
            ->whereNull('renewal_alerted_at')
            ->orderBy('id')
            ->each(function (Batch $batch) use (&$alerted) {
                if ($batch->remaining() > self::LEFT) {
                    return;
                }
                $renewed = Batch::where('council_id', $batch->council_id)->where('id', '>', $batch->id)
                    ->whereIn('status', [BatchStatus::Pending->value, BatchStatus::Confirmed->value])->exists();
                if ($renewed) {
                    return;
                }

                $council = $batch->council;
                $left = $batch->remaining();
                Alerts::send(Alerts::adminsOf($council)->push($council->teacher)->unique('id'), Alert::RENEWAL,
                    'محتاج دفعة جديدة: '.$council->displayName().' (باقي '.$left.' '.($left === 1 ? 'حلقة' : 'حلقات').')',
                    'council', $council->id, $council->id, "batch:{$batch->id}:renewal");
                $batch->forceFill(['renewal_alerted_at' => now()])->save();
                $alerted++;
            });

        return $alerted;
    }
}
