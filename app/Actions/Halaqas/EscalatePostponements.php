<?php

namespace App\Actions\Halaqas;

use App\Enums\HalaqaStatus;
use App\Enums\PostponementStatus;
use App\Models\Alert;
use App\Models\PostponementRequest;
use App\Support\Alerts;
use App\Support\Zone;

/**
 * Scheduled job: a postponement request still unanswered 2 hours before the halaqa starts (or after it started)
 * is escalated: the admin and the super admins are alerted too. Each request escalates once.
 */
class EscalatePostponements
{
    public const BEFORE_HOURS = 2;

    /** @return int how many requests were escalated by this run */
    public function __invoke(): int
    {
        $escalated = 0;
        $limit = now()->addHours(self::BEFORE_HOURS)->utc()->format('Y-m-d H:i:s');

        PostponementRequest::query()->with('halaqa.council.teacher', 'student')
            ->where('status', PostponementStatus::Pending->value)->whereNull('escalated_at')
            ->whereHas('halaqa', fn ($h) => $h->where('status', HalaqaStatus::Scheduled->value)->where('scheduled_at', '<=', $limit))
            ->orderBy('id')
            ->each(function (PostponementRequest $request) use (&$escalated) {
                $halaqa = $request->halaqa;
                Alerts::send(Alerts::adminsOf($halaqa->council), Alert::POSTPONEMENT_ESCALATED,
                    'طلب تأجيل من '.$request->student->name.' لسه من غير رد: '.$halaqa->council->displayName().' · '.Zone::show($halaqa->scheduled_at, $halaqa->council->teacher),
                    'postponement', $request->id, $halaqa->council_id, "postponement:{$request->id}:escalated");
                $request->forceFill(['escalated_at' => now()])->save();
                $escalated++;
            });

        return $escalated;
    }
}
