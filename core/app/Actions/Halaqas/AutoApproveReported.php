<?php

namespace App\Actions\Halaqas;

use App\Enums\HalaqaStatus;
use App\Models\Halaqa;

/**
 * Scheduled job: a reported halaqa is approved by itself 48 hours after the report.
 * Only reported ones (an unreported halaqa is never auto-approved). A student with a pending postponement request
 * waits (his row only); the rows of the others are approved, and his is taken by a later run once the request is answered.
 * Safe to run again and again: what is approved is not touched.
 */
class AutoApproveReported
{
    public const AFTER_HOURS = 48;

    public function __construct(private ApproveHalaqa $approve) {}

    /** @return int how many halaqas were approved by this run */
    public function __invoke(): int
    {
        $approved = 0;

        // 48 hours after the report, an absolute duration (the same in every time zone).
        // A student with a pending postponement request is skipped inside ApproveHalaqa; the others are approved.
        Halaqa::query()->awaitingApproval()
            ->where('reported_at', '<=', now()->subHours(self::AFTER_HOURS)->utc()->format('Y-m-d H:i:s'))
            ->orderBy('id')
            ->each(function (Halaqa $halaqa) use (&$approved) {
                $approved += ($this->approve)($halaqa, null) ? 1 : 0;
            });

        return $approved;
    }
}
