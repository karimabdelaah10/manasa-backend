<?php

namespace App\Models;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements JWTSubject
{
    use HasFactory, HasRoles, Notifiable;

    /** roles are kept on the "web" guard for both the dashboard and the API */
    protected string $guard_name = 'web';

    protected $fillable = [
        'name', 'phone', 'country_code', 'whatsapp', 'student_number', 'email',
        'gender', 'birth_date', 'country_id', 'status', 'hourly_rate', 'created_by', 'password',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'birth_date' => 'date',
            'hourly_rate' => 'decimal:2',
            'status' => UserStatus::class,
            'password' => 'hashed',
            'password_changed_at' => 'datetime',
        ];
    }

    /* ---- phone: always stored as the national number without leading zeros (the country code is its own column) ---- */
    protected function phone(): Attribute
    {
        return Attribute::set(fn ($value) => Phone::normalize($value));
    }

    protected function whatsapp(): Attribute
    {
        return Attribute::set(fn ($value) => Phone::normalize($value) ?: null);
    }

    /* ---- JWT ---- */
    public function getJWTIdentifier(): mixed
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims(): array
    {
        return ['roles' => $this->getRoleNames()->values()->all()];
    }

    /** a token issued (iat) before the last password change is no longer good */
    public function tokenIsStale(int $issuedAt): bool
    {
        return $this->password_changed_at !== null && $issuedAt < $this->password_changed_at->getTimestamp();
    }

    /* ---- relations ---- */
    public function children(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'guardian_student', 'guardian_id', 'student_id')->withTimestamps();
    }

    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'guardian_student', 'student_id', 'guardian_id')->withTimestamps();
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    /** the teacher's hourly rate, in the currency of their country */
    public function formattedRate(): string
    {
        if ($this->hourly_rate === null) {
            return '—';
        }

        return $this->country ? $this->country->money($this->hourly_rate) : (string) $this->hourly_rate;
    }

    public function registrationRequests(): HasMany
    {
        return $this->hasMany(RegistrationRequest::class);
    }

    public function taughtCouncils(): HasMany
    {
        return $this->hasMany(Council::class, 'teacher_id');
    }

    public function councils(): BelongsToMany
    {
        return $this->belongsToMany(Council::class, 'council_student', 'student_id')
            ->withPivot('billable_since')->withTimestamps();
    }

    public function supervisedAssignments(): HasMany
    {
        return $this->hasMany(AdminTeacherAssignment::class, 'admin_id');
    }

    public function adminAssignments(): HasMany
    {
        return $this->hasMany(AdminTeacherAssignment::class, 'teacher_id');
    }

    /** the admin currently responsible for this teacher */
    public function currentAdmin(): ?User
    {
        return $this->adminAssignments()->whereNull('ends_at')->latest('starts_at')->first()?->admin;
    }

    /** the open assignment row (ends_at null): who is responsible for this teacher now */
    public function currentAssignment(): HasOne
    {
        return $this->hasOne(AdminTeacherAssignment::class, 'teacher_id')
            ->ofMany(['starts_at' => 'max', 'id' => 'max'], fn ($q) => $q->whereNull('ends_at'));
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function ledger(): HasMany
    {
        return $this->hasMany(TeacherLedgerEntry::class, 'teacher_id');
    }

    /* ---- helpers ---- */
    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(Role::SuperAdmin->value);
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(Role::Admin->value);
    }

    public function canUseDashboard(): bool
    {
        return $this->hasAnyRole([Role::SuperAdmin->value, Role::Admin->value]);
    }
}
