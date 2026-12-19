<?php

namespace App\Support;

use App\Enums\LedgerState;
use App\Models\TeacherLedgerEntry;
use App\Models\TeacherSettlement;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** the numbers of one teacher's account: the current account, what is due, what was paid */
class TeacherAccount
{
    public static function current(User $teacher): Builder
    {
        return TeacherLedgerEntry::where('teacher_id', $teacher->id)->where('state', LedgerState::Current->value);
    }

    /** @return array{balance: float, minutes: float, hours: float, currencies: array<int, string>} */
    public static function summary(User $teacher): array
    {
        $row = self::current($teacher)->selectRaw('coalesce(sum(amount), 0) as balance, coalesce(sum(minutes), 0) as minutes')->first();
        $currencies = self::current($teacher)->whereNotNull('currency')->distinct()->pluck('currency')->all();

        return [
            'balance' => round((float) $row->balance, 2),
            'minutes' => (float) $row->minutes,
            'hours' => round((float) $row->minutes / 60, 2),
            'currencies' => $currencies,
        ];
    }

    /** the currency shown for the account: the entries' one currency, else the teacher's country now */
    public static function currency(User $teacher, array $summary): ?string
    {
        return count($summary['currencies']) === 1 ? $summary['currencies'][0] : $teacher->country?->currency_code;
    }

    /** «120.00 EGP» */
    public static function money(float|string|null $amount, ?string $currency): string
    {
        return number_format((float) $amount, 2, '.', '').' '.($currency ?? '');
    }

    public static function due(User $teacher): Builder
    {
        return TeacherSettlement::where('teacher_id', $teacher->id)->whereNull('paid_at');
    }
}
