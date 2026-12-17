<?php

namespace App\Actions\Halaqas;

use App\Enums\HalaqaStatus;
use App\Enums\NotHeldReason;
use App\Models\AuditLog;
use App\Models\Halaqa;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The admin corrects why a halaqa was not held (any time, even after approval: it never changes the pay, a halaqa
 * that was not held pays nothing). The make-up follows: created when the reason becomes teacher / academy,
 * cancelled when it becomes student. A make-up that was already held cannot be taken back: the change is refused.
 */
class ChangeNotHeldReason
{
    public function __construct(private SyncMakeupHalaqa $makeup) {}

    public function __invoke(Halaqa $halaqa, User $by, NotHeldReason $reason): Halaqa
    {
        return DB::transaction(function () use ($halaqa, $by, $reason) {
            $halaqa = Halaqa::with('council.teacher.country')->whereKey($halaqa->id)->lockForUpdate()->firstOrFail();

            $halaqa->assertNotLocked('not_held_reason');
            if ($halaqa->status !== HalaqaStatus::NotHeld) {
                throw ValidationException::withMessages(['not_held_reason' => 'السبب بيتغير في الحلقات اللي ماتعملتش بس.']);
            }
            if ($halaqa->not_held_reason === $reason) {
                return $halaqa;
            }

            $before = ['not_held_reason' => $halaqa->not_held_reason?->value, 'makeup_halaqa_id' => $halaqa->makeup()->value('id')];
            $halaqa->update(['not_held_reason' => $reason]);
            $makeup = ($this->makeup)($halaqa, $by);      // refuses (and rolls everything back) when the make-up was already held

            AuditLog::record($by, 'halaqa.not_held_reason_changed', $halaqa, $before, [
                'not_held_reason' => $reason->value, 'makeup_halaqa_id' => $makeup?->id,
            ]);

            return $halaqa->refresh();
        });
    }
}
