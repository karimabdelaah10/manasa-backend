<?php

namespace App\Models;

use App\Enums\HalaqaStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Halaqa extends Model
{
    protected $fillable = [
        'council_id', 'batch_id', 'scheduled_at', 'duration_minutes', 'status', 'is_makeup',
        'rescheduled_from_id', 'reported_by', 'reported_at', 'approved_by', 'approved_at',
        'auto_approved', 'unreported_alerted_at', 'locked',
    ];

    protected function casts(): array
    {
        return [
            'status' => HalaqaStatus::class,
            'scheduled_at' => 'datetime',
            'reported_at' => 'datetime',
            'approved_at' => 'datetime',
            'unreported_alerted_at' => 'datetime',
            'is_makeup' => 'boolean',
            'auto_approved' => 'boolean',
            'locked' => 'boolean',
        ];
    }

    public function council(): BelongsTo
    {
        return $this->belongsTo(Council::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function postponementRequests(): HasMany
    {
        return $this->hasMany(PostponementRequest::class);
    }

    public function isApproved(): bool
    {
        return $this->approved_at !== null;
    }
}
