<?php

namespace App\Models;

use App\Enums\BatchStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Batch extends Model
{
    protected $fillable = ['council_id', 'sessions_count', 'status', 'confirmed_by', 'confirmed_at', 'renewal_alerted_at'];

    protected function casts(): array
    {
        return ['status' => BatchStatus::class, 'confirmed_at' => 'datetime', 'renewal_alerted_at' => 'datetime'];
    }

    public function council(): BelongsTo
    {
        return $this->belongsTo(Council::class);
    }

    public function halaqas(): HasMany
    {
        return $this->hasMany(Halaqa::class);
    }
}
