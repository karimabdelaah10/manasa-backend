<?php

namespace App\Models;

use App\Enums\AttendanceStatus;
use App\Enums\Rating;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    protected $fillable = [
        'halaqa_id', 'student_id', 'status',
        'new_from_surah', 'new_from_ayah', 'new_to_surah', 'new_to_ayah',
        'review_from_surah', 'review_from_ayah', 'review_to_surah', 'review_to_ayah',
        'rating', 'note',
    ];

    protected function casts(): array
    {
        return ['status' => AttendanceStatus::class, 'rating' => Rating::class, 'approved_at' => 'datetime'];
    }

    public function halaqa(): BelongsTo
    {
        return $this->belongsTo(Halaqa::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }
}
