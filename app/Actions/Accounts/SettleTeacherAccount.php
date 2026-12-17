<?php

namespace App\Actions\Accounts;

use App\Enums\LedgerState;
use App\Models\AuditLog;
use App\Models\Halaqa;
use App\Models\TeacherLedgerEntry;
use App\Models\TeacherSettlement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * اعتماد الحساب: every "current" entry of the teacher becomes "settled" (due for payout) together, in one settlement.
 * The halaqas of those entries are locked: nothing that changes pay can touch them any more (corrections are adjustments).
 *
 * Refuses: nothing to settle; entries in more than one currency (the teacher's country changed); a total that is not positive.
 */
class SettleTeacherAccount
{
    public function __invoke(User $teacher, User $by, ?string $notes = null): TeacherSettlement
    {
        return DB::transaction(function () use ($teacher, $by, $notes) {
            // one settlement at a time per teacher: a second click waits here and then finds nothing current
            User::whereKey($teacher->id)->lockForUpdate()->firstOrFail();

            $entries = TeacherLedgerEntry::where('teacher_id', $teacher->id)->where('state', LedgerState::Current->value)->lockForUpdate()->get();
            if ($entries->isEmpty()) {
                throw ValidationException::withMessages(['settle' => 'مفيش رصيد جاري للمعلم ده عشان يتعتمد.']);
            }

            $currencies = $entries->pluck('currency')->unique()->values();
            if ($currencies->count() > 1 || $currencies->contains(null)) {
                throw ValidationException::withMessages(['settle' => 'الحساب الجاري فيه أكتر من عملة ('.$currencies->filter()->implode('، ').') لإن دولة المعلم اتغيرت. مينفعش يتعتمد مرة واحدة.']);
            }

            $total = round($entries->sum(fn ($e) => (float) $e->amount), 2);
            if ($total <= 0) {
                throw ValidationException::withMessages(['settle' => 'إجمالي الحساب الجاري ('.number_format($total, 2, '.', '').') مش موجب، فمش هيتعتمد. اعمل تسوية أو استنى لحد ما يزيد.']);
            }

            $now = now();
            $settlement = TeacherSettlement::create([
                'teacher_id' => $teacher->id,
                'amount' => $total,
                'currency' => $currencies->first(),
                'entries_count' => $entries->count(),
                'minutes' => $entries->sum(fn ($e) => (float) $e->minutes),
                'settled_by' => $by->id,
                'settled_at' => $now,
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
            ]);

            TeacherLedgerEntry::whereIn('id', $entries->pluck('id'))->update([
                'state' => LedgerState::Settled->value, 'settlement_id' => $settlement->id, 'settled_at' => $now, 'updated_at' => $now,
            ]);
            Halaqa::whereIn('id', $entries->pluck('halaqa_id')->filter())->update(['locked' => true]);

            AuditLog::record($by, 'teacher_account.settled', $settlement, null, [
                'teacher_id' => $teacher->id, 'amount' => number_format($total, 2, '.', ''), 'currency' => $settlement->currency,
                'entries' => $entries->count(), 'notes' => $settlement->notes,
            ]);

            return $settlement;
        });
    }
}
