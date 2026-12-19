<?php

namespace App\Actions\Accounts;

use App\Enums\LedgerState;
use App\Enums\LedgerType;
use App\Models\AuditLog;
use App\Models\Halaqa;
use App\Models\TeacherLedgerEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * تسوية: a correction after a halaqa was locked (or any other reason). Positive adds to the teacher, negative takes away.
 * It goes to the current account and is settled with the next settlement. Currency: the teacher's country now.
 */
class AddAdjustment
{
    public function __invoke(User $teacher, User $by, float|string $amount, string $reason, ?Halaqa $halaqa = null): TeacherLedgerEntry
    {
        $amount = round((float) $amount, 2);
        $reason = trim($reason);
        if ($amount == 0.0) {
            throw ValidationException::withMessages(['amount' => 'المبلغ لازم يكون مختلف عن صفر.']);
        }
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'اكتب سبب التسوية.']);
        }
        $currency = $teacher->loadMissing('country')->country?->currency_code;
        if (! $currency) {
            throw ValidationException::withMessages(['amount' => 'المعلم مالوش دولة، فمفيش عملة للتسوية.']);
        }
        if ($halaqa && (int) $halaqa->council()->value('teacher_id') !== $teacher->id) {
            throw ValidationException::withMessages(['halaqa_id' => 'الحلقة دي مش بتاعة المعلم ده.']);
        }

        return DB::transaction(function () use ($teacher, $by, $amount, $reason, $halaqa, $currency) {
            // the same lock a settlement takes: an adjustment never slips in half-way through one
            User::whereKey($teacher->id)->lockForUpdate()->firstOrFail();

            $entry = TeacherLedgerEntry::create([
                'teacher_id' => $teacher->id, 'type' => LedgerType::Adjustment, 'amount' => $amount, 'currency' => $currency,
                'state' => LedgerState::Current, 'halaqa_id' => $halaqa?->id, 'reason' => $reason, 'created_by' => $by->id,
            ]);
            AuditLog::record($by, 'teacher_account.adjusted', $entry, null, [
                'teacher_id' => $teacher->id, 'amount' => number_format($amount, 2, '.', ''), 'currency' => $currency, 'reason' => $reason, 'halaqa_id' => $halaqa?->id,
            ]);

            return $entry;
        });
    }
}
