<?php

namespace App\Actions\Councils;

use App\Enums\BatchStatus;
use App\Models\Alert;
use App\Models\AuditLog;
use App\Support\Alerts;
use App\Models\Batch;
use App\Models\Council;
use App\Models\User;

/** a batch (دفعة): a number of halaqas for the whole council. Pending until an admin confirms it. */
class CreateBatch
{
    public function __invoke(Council $council, User $by, int $sessionsCount): Batch
    {
        $batch = $council->batches()->create(['sessions_count' => $sessionsCount, 'status' => BatchStatus::Pending]);

        // a new batch answers the "renew" alert of this council
        Alerts::resolve('council', $council->id, [Alert::RENEWAL]);

        AuditLog::record($by, 'batch.created', $batch, null, ['council_id' => $council->id, 'sessions_count' => $sessionsCount, 'status' => 'pending']);

        return $batch;
    }
}
