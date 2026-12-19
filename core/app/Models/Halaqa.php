<?php

namespace App\Models;

use App\Enums\HalaqaStatus;
use App\Enums\NotHeldReason;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Halaqa extends Model
{
    protected $fillable = [
        'council_id', 'batch_id', 'scheduled_at', 'duration_minutes', 'status', 'not_held_reason', 'is_makeup',
        'rescheduled_from_id', 'makeup_of_id', 'reported_by', 'reported_at', 'approved_by', 'approved_at',
        'auto_approved', 'unreported_alerted_at', 'locked',
    ];

    protected function casts(): array
    {
        return [
            'status' => HalaqaStatus::class,
            'not_held_reason' => NotHeldReason::class,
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

    /** the halaqa this one makes up for (null: it is not a make-up) */
    public function makeupOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'makeup_of_id');
    }

    /** the live make-up created for this halaqa (a cancelled one does not count) */
    public function makeup(): HasOne
    {
        return $this->hasOne(self::class, 'makeup_of_id')->where('status', '!=', HalaqaStatus::Cancelled->value)->latestOfMany();
    }

    public function hasPendingPostponement(): bool
    {
        return $this->postponementRequests()->where('status', 'pending')->exists();
    }

    /** @return array<int, int> students whose postponement request waits for an answer: only their rows wait */
    public function pendingStudentIds(): array
    {
        return $this->postponementRequests()->where('status', 'pending')->pluck('student_id')->map(fn ($id) => (int) $id)->all();
    }

    /** a student row nobody approved yet */
    public function hasUnapprovedRows(): bool
    {
        return $this->attendances()->whereNull('approved_at')->exists();
    }

    /** reported, and something is left to approve: the halaqa itself, or the row of a student who was waiting */
    public function scopeAwaitingApproval(Builder $q): Builder
    {
        return $q->whereIn('status', [HalaqaStatus::Held->value, HalaqaStatus::NotHeld->value])->whereNotNull('reported_at')
            ->where(fn ($w) => $w->whereNull('approved_at')->orWhereHas('attendances', fn ($a) => $a->whereNull('approved_at')));
    }

    /** its pay entry is inside a settlement (brief 099): nothing that changes pay may touch it, corrections are adjustments */
    public function isLocked(): bool
    {
        return (bool) $this->locked;
    }

    /** @throws \Illuminate\Validation\ValidationException */
    public function assertNotLocked(string $key = 'halaqa'): void
    {
        if ($this->isLocked()) {
            throw \Illuminate\Validation\ValidationException::withMessages([$key => 'أجر الحلقة دي اتعتمد في حساب المعلم ومينفعش تتغير. لو في تصحيح اعمل تسوية من حسابات المعلمين.']);
        }
    }

    /** the teacher's report was saved (held or not held) */
    public function isReported(): bool
    {
        return $this->reported_at !== null;
    }

    /** approved for at least one student: this is the moment the teacher is paid */
    public function isApproved(): bool
    {
        return $this->approved_at !== null;
    }

    /** approved, and no student row is still waiting */
    public function isFullyApproved(): bool
    {
        return $this->isApproved() && ! $this->hasUnapprovedRows();
    }
}
