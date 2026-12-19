<?php

namespace App\Actions\Accounts;

use App\Enums\LedgerState;
use App\Models\AuditLog;
use App\Models\TeacherLedgerEntry;
use App\Models\TeacherSettlement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** صرف: the teacher received the settlement's full amount. The settlement and its entries become paid. No partial payouts. */
class PayoutSettlement
{
    public function __invoke(TeacherSettlement $settlement, User $by, string $method, ?string $reference = null): TeacherSettlement
    {
        $method = trim($method);
        if ($method === '') {
            throw ValidationException::withMessages(['payment_method' => 'اكتب طريقة الصرف.']);
        }

        return DB::transaction(function () use ($settlement, $by, $method, $reference) {
            $settlement = TeacherSettlement::whereKey($settlement->id)->lockForUpdate()->firstOrFail();
            if ($settlement->isPaid()) {
                throw ValidationException::withMessages(['payout' => 'الاعتماد ده اتصرف قبل كده.']);
            }

            $now = now();
            $settlement->update([
                'paid_by' => $by->id, 'paid_at' => $now, 'payment_method' => $method,
                'payment_reference' => $reference !== null && trim($reference) !== '' ? trim($reference) : null,
            ]);
            TeacherLedgerEntry::where('settlement_id', $settlement->id)->update(['state' => LedgerState::Paid->value, 'paid_at' => $now, 'updated_at' => $now]);

            AuditLog::record($by, 'teacher_account.paid', $settlement, ['paid_at' => null], [
                'teacher_id' => $settlement->teacher_id, 'amount' => (string) $settlement->amount, 'currency' => $settlement->currency,
                'payment_method' => $method, 'payment_reference' => $settlement->payment_reference,
            ]);

            return $settlement->refresh();
        });
    }
}
