<?php

namespace App\Models;

use App\Enums\Role;
use App\Enums\UserStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
        'gender', 'birth_date', 'country', 'status', 'hourly_rate', 'password',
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
        ];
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

    /* ---- relations ---- */
    public function children(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'guardian_student', 'guardian_id', 'student_id')->withTimestamps();
    }

    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'guardian_student', 'student_id', 'guardian_id')->withTimestamps();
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

    public function canUseDashboard(): bool
    {
        return $this->hasAnyRole([Role::SuperAdmin->value, Role::Admin->value]);
    }
}
