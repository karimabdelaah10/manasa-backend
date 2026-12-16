<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegistrationRequestFile extends Model
{
    protected $fillable = ['kind', 'disk', 'path', 'original_name', 'mime', 'size'];

    public function request(): BelongsTo
    {
        return $this->belongsTo(RegistrationRequest::class, 'registration_request_id');
    }

    public function isAudio(): bool
    {
        return str_starts_with((string) $this->mime, 'audio/') || str_starts_with((string) $this->mime, 'video/webm');
    }
}
