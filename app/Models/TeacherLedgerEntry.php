<?php

namespace App\Models;

use App\Enums\LedgerState;
use App\Enums\LedgerType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherLedgerEntry extends Model
{
    protected $table = 'teacher_ledger';

    protected $fillable = [
        'teacher_id', 'type', 'amount', 'minutes', 'state', 'halaqa_id', 'reason',
        'created_by', 'settled_at', 'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => LedgerType::class,
            'state' => LedgerState::class,
            'amount' => 'decimal:2',
            'settled_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function halaqa(): BelongsTo
    {
        return $this->belongsTo(Halaqa::class);
    }
}
