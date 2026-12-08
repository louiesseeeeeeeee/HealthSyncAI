<?php

namespace App\Services;

use App\Models\SecurityEvent;
use App\Models\User;

class SecurityEventRecorder
{
    /**
     * @param  array<string, bool|int|string>  $metadata
     */
    public function record(
        string $eventType,
        ?User $actor = null,
        ?User $target = null,
        ?string $subject = null,
        array $metadata = [],
    ): void {
        SecurityEvent::query()->create([
            'event_type' => $eventType,
            'actor_user_id' => $this->persistedUserId($actor),
            'target_user_id' => $this->persistedUserId($target),
            'subject_fingerprint' => $this->fingerprint($subject),
            'metadata' => $this->safeMetadata($metadata),
            'occurred_at' => now(),
        ]);
    }

    private function fingerprint(?string $subject): ?string
    {
        $key = config('app.key');

        if (blank($subject) || ! is_string($key) || blank($key)) {
            return null;
        }

        return hash_hmac('sha256', mb_strtolower(trim($subject)), $key);
    }

    private function persistedUserId(?User $user): ?int
    {
        if (! $user?->exists || ! User::query()->whereKey($user->getKey())->exists()) {
            return null;
        }

        return (int) $user->getKey();
    }

    /**
     * @param  array<string, bool|int|string>  $metadata
     * @return array<string, bool|int|string>
     */
    private function safeMetadata(array $metadata): array
    {
        $allowedKeys = [
            'from_role',
            'to_role',
            'is_active',
            'source',
            'identity_type',
            'rows_created',
            'rows_skipped',
            'rows_failed',
            'records_removed',
            'records_blocked',
            'student_records_removed',
            'employee_records_removed',
            'provider_id',
            'previous_status',
            'new_status',
            'conflicts_count',
        ];

        return array_filter(
            $metadata,
            fn (bool|int|string $value, string $key): bool => in_array($key, $allowedKeys, true)
                && (is_bool($value) || is_int($value) || is_string($value)),
            ARRAY_FILTER_USE_BOTH,
        );
    }
}
