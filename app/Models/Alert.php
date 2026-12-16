<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Alert extends Model
{
    public const UNREPORTED = 'unreported_halaqa';

    public const POSTPONEMENT_REQUESTED = 'postponement_requested';

    public const POSTPONEMENT_ESCALATED = 'postponement_escalated';

    public const RENEWAL = 'renewal_needed';

    public const MAKEUP_BLOCKED = 'makeup_not_created';

    protected $fillable = ['user_id', 'type', 'subject', 'subject_type', 'subject_id', 'council_id', 'dedupe_key', 'read_at', 'resolved_at'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** alerts a person still has to look at: not read, not resolved */
    public function scopeOpenFor(Builder $q, User $user): Builder
    {
        return $q->where('user_id', $user->id)->whereNull('read_at')->whereNull('resolved_at');
    }
}
