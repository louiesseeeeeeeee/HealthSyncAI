<?php

namespace App\Models;


use App\Models\Concerns\BelongsToCampus;
use App\Notifications\StaffPasswordResetNotification;
use Database\Factories\UserFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\MustVerifyEmail;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail as MustVerifyEmailContract;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Jetstream\HasProfilePhoto;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmailContract
{
    
    use BelongsToCampus;
public const ROLE_CLINIC_STAFF = 'clinic_staff';

    public const ROLE_ADMIN = 'admin';

    public const ROLE_STUDENT = 'student';

    public const ROLE_SUPER_ADMIN = 'super_admin';

    public const ROLE_PHYSICIAN = 'physician';

    public const ROLE_DENTIST = 'dentist';

    public const ROLE_DISABLED = 'disabled';

    public const CREATABLE_ROLES = [
        self::ROLE_SUPER_ADMIN,
        self::ROLE_ADMIN,
        self::ROLE_PHYSICIAN,
        self::ROLE_DENTIST,
        self::ROLE_CLINIC_STAFF,
    ];

    public const STUDENT_YEAR_LEVELS = [
        '1st Year',
        '2nd Year',
        '3rd Year',
        '4th Year',
        '5th Year',
    ];

    public const APPROVAL_PENDING = 'pending';

    public const APPROVAL_APPROVED = 'approved';

    public const APPROVAL_REJECTED = 'rejected';

    use HasApiTokens;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasProfilePhoto;
    use MustVerifyEmail;
    use Notifiable;
    use TwoFactorAuthenticatable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'first_name',
        'middle_name',
        'last_name',
        'email',
        'password',
        'role',
        'approval_status',
        'is_active',
        'campus',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_recovery_codes',
        'two_factor_secret',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var array<int, string>
     */
    protected $appends = [
        'profile_photo_url',
    ];

        protected static function booted(): void
    {
        static::deleting(static function (self $user): void {
            if (! in_array($user->approval_status, [self::APPROVAL_PENDING, self::APPROVAL_REJECTED], true)) {
                throw new AuthorizationException('User account deletion is permanently disabled.');
            }
        });
    }


    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    protected function profilePhotoUrl(): Attribute
    {
        return Attribute::get(fn (): string => $this->profile_photo_path
            ? route('profile-photos.show', $this)
            : asset('images/user-avatar.svg'));
    }

    public function isClinicStaff(): bool
    {
        return $this->role === self::ROLE_CLINIC_STAFF;
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function isStudent(): bool
    {
        return $this->role === self::ROLE_STUDENT;
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === self::ROLE_SUPER_ADMIN;
    }

    public function isPhysician(): bool
    {
        return in_array($this->role, [self::ROLE_PHYSICIAN, self::ROLE_DENTIST], true);
    }

    public function isDentist(): bool
    {
        return $this->role === self::ROLE_DENTIST;
    }

    public function hasWorkspaceAccess(): bool
    {
        return $this->is_active && $this->approval_status === self::APPROVAL_APPROVED;
    }

    public function roleLabel(): string
    {
        return match ($this->role) {
            self::ROLE_CLINIC_STAFF => 'Clinic Staff',
            self::ROLE_ADMIN => 'Admin',
            self::ROLE_STUDENT => 'Student',
            self::ROLE_SUPER_ADMIN => 'Super Admin',
            self::ROLE_PHYSICIAN => 'Physician',
            self::ROLE_DENTIST => 'Dentist',
            self::ROLE_DISABLED => 'Deactivated',
            default => 'Unassigned',
        };
    }

    public function appointmentRescheduleHistories(): HasMany
    {
        return $this->hasMany(AppointmentRescheduleHistory::class, 'rescheduled_by_user_id');
    }

    public function studentProfile(): HasOne
    {
        return $this->hasOne(StudentProfile::class);
    }

    public function sendPasswordResetNotification($token): void
    {
        if (! $this->isClinicStaff() && ! $this->isAdmin() && ! $this->isStudent() && ! $this->isSuperAdmin() && ! $this->isPhysician()) {
            return;
        }

        $resetUrl = route('password.reset', [
            'token' => $token,
            'email' => $this->getEmailForPasswordReset(),
        ]);

        $this->notify(new StaffPasswordResetNotification(
            token: $token,
            resetUrl: $resetUrl,
            idempotencyKey: 'password-reset-'.$this->id.'-'.hash('sha256', $token),
        ));
    }

    public function sendEmailVerificationNotification(): void
    {
        if ($this->isSuperAdmin()) {
            $this->notify(new VerifyEmail);
        }
    }

    protected function defaultProfilePhotoUrl(): string
    {
        $initials = collect(explode(' ', trim((string) $this->name)))
            ->filter()
            ->take(2)
            ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('');

        $label = htmlspecialchars($initials !== '' ? $initials : 'U', ENT_QUOTES, 'UTF-8');
        $svg = '<svg xmlns="http://w3.org" width="128" height="128" viewBox="0 0 128 128">'
            . '<rect width="128" height="128" rx="64" fill="#192f52"/>'
            . '<text x="50%" y="52%" dominant-baseline="middle" text-anchor="middle" fill="#ffffff" font-family="Inter, Arial, sans-serif" font-size="48" font-weight="800">'
            . $label
            . '</text></svg>';

        return 'data:image/svg+xml;utf8,' . rawurlencode($svg);
    }
}
