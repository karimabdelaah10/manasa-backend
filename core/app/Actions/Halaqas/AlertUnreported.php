<?php

namespace App\Actions\Halaqas;

use App\Enums\HalaqaStatus;
use App\Models\Alert;
use App\Models\Halaqa;
use App\Support\Alerts;
use App\Support\Zone;

/**
 * Scheduled job: a halaqa whose time passed and that nobody reported is NOT approved. At midnight at the end of the
 * halaqa's day (in the council teacher's time zone) the admin and the super admins get an alert.
 * Each halaqa alerts once (unreported_alerted_at + the alert's dedupe key).
 */
class AlertUnreported
{
    /** @return int how many halaqas were alerted by this run */
    public function __invoke(): int
    {
        $alerted = 0;

        Halaqa::query()->with('council.teacher.country')
            ->where('status', HalaqaStatus::Scheduled->value)
            ->whereNull('reported_at')->whereNull('unreported_alerted_at')
            ->where('scheduled_at', '<', now()->utc()->format('Y-m-d H:i:s'))
            ->orderBy('id')
            ->each(function (Halaqa $halaqa) use (&$alerted) {
                $zone = Zone::of($halaqa->council->teacher);
                $endOfDay = $halaqa->scheduled_at->copy()->setTimezone($zone)->endOfDay();
                if (now()->lte($endOfDay)) {
                    return;      // the day is not over yet (in the teacher's zone)
                }

                Alerts::send(Alerts::adminsOf($halaqa->council), Alert::UNREPORTED,
                    'حلقة ماتقدمش عنها تقرير: '.$halaqa->council->displayName().' · '.Zone::show($halaqa->scheduled_at, $halaqa->council->teacher),
                    'halaqa', $halaqa->id, $halaqa->council_id, "halaqa:{$halaqa->id}:unreported");
                $halaqa->forceFill(['unreported_alerted_at' => now()])->save();
                $alerted++;
            });

        return $alerted;
    }
}
