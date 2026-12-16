<?php

namespace App\Actions\Halaqas;

use App\Models\Halaqa;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** the admin records a halaqa himself: the report is saved (audited) and approved at once */
class RecordHalaqaByAdmin
{
    public function __construct(private ReportHalaqa $report, private ApproveHalaqa $approve) {}

    public function __invoke(Halaqa $halaqa, User $admin, bool $held, array $rows = [], ?string $reason = null): Halaqa
    {
        return DB::transaction(function () use ($halaqa, $admin, $held, $rows, $reason) {
            $halaqa = ($this->report)($halaqa, $admin, $held, $rows, $reason);
            ($this->approve)($halaqa, $admin);

            return $halaqa->refresh();
        });
    }
}
