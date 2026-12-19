<?php

namespace App\Models;

use App\Enums\BatchStatus;
use App\Enums\CouncilStatus;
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
            'status' => CouncilStatus::class,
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

    public function displayName(): string
    {
        return $this->name ?: 'مجلس رقم '.$this->id;
    }

    /** the batch the council is living on now: the first confirmed one that still has halaqas left */
    public function currentBatch(): ?Batch
    {
        $live = $this->batches->whereIn('status', [BatchStatus::Confirmed, BatchStatus::Finished]);

        return $live->first(fn (Batch $b) => $b->status === BatchStatus::Confirmed && $b->remaining() > 0) ?? $live->last();
    }

    /** responsibility isn't a column: it follows the teacher's current admin */
    public function responsibleAdmin(): ?User
    {
        return $this->teacher?->currentAdmin();
    }
}
