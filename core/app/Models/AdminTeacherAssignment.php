<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

class AdminTeacherAssignment extends Model
{
    protected $fillable = ['admin_id', 'teacher_id', 'starts_at', 'ends_at', 'assigned_by'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        // a teacher who is also an admin can never be under their own responsibility
        static::saving(function (self $a) {
            if ((int) $a->admin_id === (int) $a->teacher_id) {
                throw new InvalidArgumentException('An admin cannot supervise themselves.');
            }
        });
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }
}
