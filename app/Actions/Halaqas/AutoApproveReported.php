<?php

namespace App\Actions\Halaqas;

use App\Enums\HalaqaStatus;
use App\Models\Halaqa;

/**
 * Scheduled job: a reported halaqa is approved by itself 48 hours after the report.
 * Only reported ones (an unreported halaqa is never auto-approved), and never one with a pending postponement
 * request. Safe to run again and again: approved halaqas are not touched.
 */
class AutoApproveReported
{
    public const AFTER_HOURS = 48;

    public function __construct(private ApproveHalaqa $approve) {}

    /** @return int how many halaqas were approved by this run */
    public function __invoke(): int
    {
        $approved = 0;

        Halaqa::query()
            ->whereIn('status', [HalaqaStatus::Held->value, HalaqaStatus::NotHeld->value])
            ->whereNotNull('reported_at')->whereNull('approved_at')
            ->where('reported_at', '<=', now()->subHours(self::AFTER_HOURS)->utc()->format('Y-m-d H:i:s'))
            ->whereDoesntHave('postponementRequests', fn ($q) => $q->where('status', 'pending'))
            ->orderBy('id')
            ->each(function (Halaqa $halaqa) use (&$approved) {
                $approved += ($this->approve)($halaqa, null) ? 1 : 0;
            });

        return $approved;
    }
}
