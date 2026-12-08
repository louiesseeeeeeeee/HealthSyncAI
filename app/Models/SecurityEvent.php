<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class SecurityEvent extends Model
{
    public const LOGIN_SUCCEEDED = 'auth.login_succeeded';

    public const LOGIN_FAILED = 'auth.login_failed';

    public const LOGGED_OUT = 'auth.logged_out';

    public const SESSION_TIMED_OUT = 'auth.session_timed_out';

    public const PASSWORD_RESET = 'auth.password_reset';

    public const EMAIL_VERIFIED = 'auth.email_verified';

    public const ACCOUNT_ROLE_CHANGED = 'account.role_changed';

    public const ACCOUNT_CREATED = 'account.created';

    public const PROFILE_UPDATED = 'account.profile_updated';

    public const STUDENT_ID_REVIEWED = 'account.student_id_reviewed';

    public const APPLICATION_APPROVED = 'account.application_approved';

    public const APPLICATION_REJECTED = 'account.application_rejected';

    public const ACCOUNT_ACTIVATED = 'account.activated';

    public const ACCOUNT_DEACTIVATED = 'account.deactivated';

    public const STUDENT_IDENTITY_IMPORT_COMPLETED = 'identity.student_import_completed';

    public const IDENTITY_IMPORT_COMPLETED = 'identity.import_completed';

    public const PHYSICIAN_CONSULTATION_RECORDED = 'clinical.physician_consultation_recorded';

    public const PATIENT_CREATED = 'clinical.patient_created';

    public const PATIENT_UPDATED = 'clinical.patient_updated';

    public const IDENTITY_UPDATED = 'identity.record_updated';

    public const DUPLICATE_IDENTITIES_RESOLVED = 'identity.duplicates_resolved';

    public const STUDENT_REQUIREMENT_UPDATED = 'clinical.student_requirement_updated';

    public const APPOINTMENT_CREATED = 'clinical.appointment_created';

    public const APPOINTMENT_UPDATED = 'clinical.appointment_updated';

    public const PROVIDER_SCHEDULE_UPDATED = 'clinical.provider_schedule_updated';

    public const PROVIDER_DUTY_OVERRIDDEN = 'clinical.provider_duty_overridden';

    public const PROVIDER_DUTY_CONFLICT_REVIEWED = 'clinical.provider_duty_conflict_reviewed';

    public const MEDICAL_SUPPLIES_DISPENSED = 'clinical.medical_supplies_dispensed';

    public const MEDICAL_SUPPLY_DISPENSE_REVERSED = 'clinical.medical_supply_dispense_reversed';

    public const QUEUE_ENTRY_REGISTERED = 'clinical.queue_entry_registered';

    public const QUEUE_ENTRY_CALLED = 'clinical.queue_entry_called';

    public const QUEUE_ENTRY_COMPLETED = 'clinical.queue_entry_completed';

    public const CHECK_IN_REJECTED = 'clinical.check_in_rejected';

    public const PRESCRIPTION_CREATED = 'clinical.prescription_created';

    public const PRESCRIPTION_UPDATED = 'clinical.prescription_updated';

    public const STAFF_ACTIVITY_EXPORT_REQUESTED = 'activity.staff_export_requested';

    public const STAFF_ACTIVITY_TYPES = [
        self::PATIENT_CREATED,
        self::PATIENT_UPDATED,
        self::IDENTITY_UPDATED,
        self::DUPLICATE_IDENTITIES_RESOLVED,
        self::STUDENT_REQUIREMENT_UPDATED,
        self::STUDENT_IDENTITY_IMPORT_COMPLETED,
        self::IDENTITY_IMPORT_COMPLETED,
        self::APPOINTMENT_CREATED,
        self::APPOINTMENT_UPDATED,
        self::PROVIDER_SCHEDULE_UPDATED,
        self::PROVIDER_DUTY_OVERRIDDEN,
        self::PROVIDER_DUTY_CONFLICT_REVIEWED,
        self::MEDICAL_SUPPLIES_DISPENSED,
        self::MEDICAL_SUPPLY_DISPENSE_REVERSED,
        self::QUEUE_ENTRY_REGISTERED,
        self::QUEUE_ENTRY_CALLED,
        self::QUEUE_ENTRY_COMPLETED,
        self::CHECK_IN_REJECTED,
        self::PRESCRIPTION_CREATED,
        self::PRESCRIPTION_UPDATED,
        self::PHYSICIAN_CONSULTATION_RECORDED,
    ];

    protected $fillable = [
        'event_type',
        'actor_user_id',
        'target_user_id',
        'subject_fingerprint',
        'metadata',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Security events are append-only.'));
        static::deleting(fn () => throw new LogicException('Security events are append-only.'));
    }

    public function scopeForStaffActivity(Builder $query): Builder
    {
        return $query
            ->whereIn('event_type', self::STAFF_ACTIVITY_TYPES)
            ->whereHas('actor', fn (Builder $actors): Builder => $actors->where('role', User::ROLE_CLINIC_STAFF));
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }
}
