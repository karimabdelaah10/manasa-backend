<?php

namespace App\Models;

use App\Enums\CouncilType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Council extends Model
{
    protected $fillable = ['name', 'type', 'teacher_id', 'created_by', 'starts_at', 'ends_at', 'weekly_slots', 'status'];

    protected function casts(): array
    {
        return [
            'type' => CouncilType::class,
            'starts_at' => 'date',
            'ends_at' => 'date',
            'weekly_slots' => 'array',
        ];
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'council_student', 'council_id', 'student_id')
            ->withPivot('billable_since')->withTimestamps();
    }

    public function batches(): HasMany
    {
        return $this->hasMany(Batch::class);
    }

    public function halaqas(): HasMany
    {
        return $this->hasMany(Halaqa::class);
    }

    /** responsibility isn't a column: it follows the teacher's current admin */
    public function responsibleAdmin(): ?User
    {
        return $this->teacher?->currentAdmin();
    }
}
