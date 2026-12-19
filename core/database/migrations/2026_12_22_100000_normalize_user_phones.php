<?php

use App\Support\Phone;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Phones are stored as the national number without leading zeros (01011112222 -> 1011112222).
 * If two live account owners would end up on the same phone, nothing is changed and the migration stops
 * with the list, so a person can decide which account stays.
 */
return new class extends Migration
{
    public function up(): void
    {
        $users = DB::table('users')->get(['id', 'phone', 'whatsapp', 'student_number', 'status']);

        $empty = $users->filter(fn ($u) => Phone::normalize($u->phone) === '');
        if ($empty->isNotEmpty()) {
            throw new RuntimeException('Phone normalization stopped: no digits left in the phone of user ids '.$empty->pluck('id')->implode(', ').'.');
        }

        // the same rule EnsurePhoneIsFree uses: one account owner (no student number) per phone, rejected ones do not count
        $clashes = $users->filter(fn ($u) => $u->student_number === null && $u->status !== 'rejected')
            ->groupBy(fn ($u) => Phone::normalize($u->phone))
            ->filter(fn ($group) => $group->count() > 1);

        if ($clashes->isNotEmpty()) {
            $lines = $clashes->map(fn ($group, $phone) => $phone.' => user ids '.$group->pluck('id')->implode(', '))->implode('; ');
            throw new RuntimeException('Phone normalization stopped, nothing was changed. These phones would be shared by more than one account owner: '.$lines);
        }

        DB::transaction(function () use ($users) {
            foreach ($users as $u) {
                $phone = Phone::normalize($u->phone);
                $whatsapp = Phone::normalize($u->whatsapp) ?: null;
                if ($phone !== $u->phone || $whatsapp !== $u->whatsapp) {
                    DB::table('users')->where('id', $u->id)->update(['phone' => $phone, 'whatsapp' => $whatsapp]);
                }
            }
        });
    }

    public function down(): void
    {
        // the leading zeros are not recoverable (they were a habit of typing, not data)
    }
};
