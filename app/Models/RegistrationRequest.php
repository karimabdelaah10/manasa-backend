<?php

namespace App\Models;

use App\Enums\RequestStatus;
use App\Enums\RequestType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RegistrationRequest extends Model
{
    protected $fillable = ['reference', 'type', 'user_id', 'status', 'payload', 'reviewed_by', 'reviewed_at', 'review_note'];

    protected function casts(): array
    {
        return [
            'type' => RequestType::class,
            'status' => RequestStatus::class,
            'payload' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function files(): HasMany
    {
        return $this->hasMany(RegistrationRequestFile::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [RequestStatus::Pending, RequestStatus::NeedsInfo], true);
    }
}
