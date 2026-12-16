<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Enums\PostponementStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PostponementRequest extends Model
{
    protected $fillable = [
        'halaqa_id', 'student_id', 'requested_by', 'reason', 'status',
        'decided_by', 'decided_at', 'escalated_at', 'new_halaqa_id',
    ];

    protected function casts(): array
    {
        return ['status' => PostponementStatus::class, 'decided_at' => UtcDateTime::class, 'escalated_at' => UtcDateTime::class];
    }

    public function halaqa(): BelongsTo
    {
        return $this->belongsTo(Halaqa::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function newHalaqa(): BelongsTo
    {
        return $this->belongsTo(Halaqa::class, 'new_halaqa_id');
    }
}
