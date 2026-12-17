<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** one settlement (اعتماد الحساب): all the teacher's current entries at that moment, due until the payout */
class TeacherSettlement extends Model
{
    protected $fillable = [
        'teacher_id', 'amount', 'currency', 'entries_count', 'minutes', 'settled_by', 'settled_at', 'notes',
        'paid_by', 'paid_at', 'payment_method', 'payment_reference',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'minutes' => 'decimal:2', 'settled_at' => 'datetime', 'paid_at' => 'datetime'];
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function settler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'settled_by');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(TeacherLedgerEntry::class, 'settlement_id');
    }

    public function isPaid(): bool
    {
        return $this->paid_at !== null;
    }

    public function hours(): float
    {
        return round((float) $this->minutes / 60, 2);
    }
}
