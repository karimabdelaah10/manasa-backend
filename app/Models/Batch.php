<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Enums\BatchStatus;
use App\Enums\HalaqaStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Batch extends Model
{
    protected $fillable = ['council_id', 'sessions_count', 'status', 'confirmed_by', 'confirmed_at', 'renewal_alerted_at'];

    protected function casts(): array
    {
        return ['status' => BatchStatus::class, 'confirmed_at' => UtcDateTime::class, 'renewal_alerted_at' => UtcDateTime::class];
    }

    public function council(): BelongsTo
    {
        return $this->belongsTo(Council::class);
    }

    public function halaqas(): HasMany
    {
        return $this->hasMany(Halaqa::class);
    }

    /**
     * halaqas that were deducted from the batch: the ones actually held.
     * Uses `done_count` when the list loaded it (withCount), else asks the database.
     */
    public function doneCount(): int
    {
        return (int) ($this->done_count ?? $this->halaqas()->where('status', HalaqaStatus::Held->value)->count());
    }

    public function remaining(): int
    {
        return max(0, $this->sessions_count - $this->doneCount());
    }
}
