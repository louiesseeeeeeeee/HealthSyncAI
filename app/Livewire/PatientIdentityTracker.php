<?php

namespace App\Livewire;

use App\Livewire\Concerns\AuthorizesClinicStaff;
use App\Models\PatientIdentity as Identity;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Services\SecurityEventRecorder;
use App\Support\ClinicTime;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use RuntimeException;

class PatientIdentityTracker extends Component
{
    use AuthorizesClinicStaff;
    use WithPagination;

    public string $search = '';

    public string $typeFilter = 'student';

        public string $sortBy = 'name_asc';
    public string $programFilter = '';
    public string $yearLevelFilter = '';

    /**
     * @var list<int>
     */
    public array $selectedIdentityIds = [];

    public function updatedSortBy(): void
    {
        $this->resetPage();
    }

    public function updatedProgramFilter(): void
    {
        $this->resetPage();
    }

    public function updatedYearLevelFilter(): void
    {
        $this->resetPage();
    }

    public function selectVisibleIdentities(): void
    {
        $this->selectedIdentityIds = $this->identityQuery()
            ->paginate(10)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }


    public function selectAllMatchingIdentities(): void
    {
        $this->selectedIdentityIds = $this->identityQuery()
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    public function clearSelectedIdentities(): void
    {
        $this->selectedIdentityIds = [];
    }

    public function deleteSelectedIdentities(SecurityEventRecorder $events): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->hasWorkspaceAccess() && $user->isAdmin(), 403);

        $ids = array_values(array_unique(array_map('intval', $this->selectedIdentityIds)));
        if ($ids === []) {
            $this->addError('selectedIdentityIds', 'Select at least one identity record to delete.');
            return;
        }

        $identities = Identity::query()
            ->whereIn('id', $ids)
            ->withCount(['requirements', 'requirementHistories'])
            ->get();

        $deleted = 0;
        $skippedProtected = 0;

        DB::transaction(function () use ($identities, $user, $events, &$deleted, &$skippedProtected): void {
            foreach ($identities as $identity) {
                if ($this->hasProtectedRecords($identity)) {
                    $skippedProtected++;
                    continue;
                }
                $identity->delete();
                $deleted++;
            }

            if ($deleted > 0) {
                $events->record(
                    SecurityEvent::IDENTITY_UPDATED,
                    actor: $user,
                    metadata: [
                        'source' => 'bulk_delete',
                        'deleted_count' => $deleted,
                        'skipped_protected' => $skippedProtected,
                    ],
                );
            }
        });

        $this->selectedIdentityIds = [];
        $this->resetPage();

        $msg = "{$deleted} identity record(s) permanently deleted.";
        if ($skippedProtected > 0) {
            $msg .= " {$skippedProtected} record(s) linked to patient charts or requirements were protected and kept.";
        }
        if (auth()->user()?->isAdmin()) {
            $actor = trim((string) (auth()->user()?->name ?? 'Admin'));
            $fullName = trim("{$this->firstName} {$this->lastName}");
            $actionVerb = $this->editingIdentityId ? 'updated' : 'added';
            $clinicStaff = \App\Models\User::query()
                ->where('role', \App\Models\User::ROLE_CLINIC_STAFF)
                ->where('is_active', true)
                ->get();

            if ($clinicStaff->isNotEmpty()) {
                \Illuminate\Support\Facades\Notification::send(
                    $clinicStaff,
                    new \App\Notifications\StudentIdentitiesUpdatedNotification(
                        'Student Identities Updated',
                        "{$actor} {$actionVerb} student identity record for {$fullName}."
                    )
                );
            }
        }

        session()->flash('status', $msg);
    }

    public bool $showForm = false;

    public bool $showDuplicateResolver = false;

    public bool $showDuplicateReview = false;

    /**
     * @var array<string, string>
     */
    public array $duplicateKeepIds = [];

    #[Locked]
    public ?string $reviewedDuplicateSelectionSignature = null;

    #[Locked]
    public ?int $editingIdentityId = null;

    public string $identityType = 'student';

    public string $schoolId = '';

    public string $employeeId = '';

    public string $firstName = '';

    public string $middleName = '';

    public string $lastName = '';

    public string $dateOfBirth = '';

    public string $program = '';

    public string $yearLevel = '';

    public string $department = '';

    public string $position = '';

    public bool $identityVerified = false;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedTypeFilter(): void
    {
        $this->resetPage();
    }

    public function updatedDuplicateKeepIds(): void
    {
        $this->showDuplicateReview = false;
        $this->reviewedDuplicateSelectionSignature = null;
    }

    public function updatedIdentityType(): void
    {
        $this->identityVerified = false;

        if ($this->identityType === 'student') {
            $this->employeeId = '';
            $this->department = '';
            $this->position = '';
        } elseif ($this->identityType === 'employee') {
            $this->schoolId = '';
            $this->program = '';
            $this->yearLevel = '';
        }

        $this->resetValidation([
            'schoolId',
            'employeeId',
            'program',
            'yearLevel',
            'department',
            'position',
        ]);
    }

    public function openForm(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function editIdentity(int $identityId): void
    {
        $identity = Identity::query()->findOrFail($identityId);

        $this->resetForm();
        $this->editingIdentityId = $identity->id;
        $this->identityType = $identity->identity_type;
        $this->schoolId = $identity->school_id ?? '';
        $this->employeeId = $identity->employee_id ?? '';
        $this->firstName = $identity->first_name;
        $this->middleName = $identity->middle_name ?? '';
        $this->lastName = $identity->last_name;
        $this->dateOfBirth = $identity->date_of_birth?->toDateString() ?? '';
        $this->program = $identity->program ?? '';
        $this->yearLevel = $identity->year_level ?? '';
        $this->department = $identity->department ?? '';
        $this->position = $identity->position ?? '';
        $this->identityVerified = false;
        $this->showForm = true;
    }

    public function saveIdentity(SecurityEventRecorder $events): void
    {
        $this->schoolId = strtoupper(trim($this->schoolId));
        $this->employeeId = strtoupper(trim($this->employeeId));
        $this->firstName = trim($this->firstName);
        $this->middleName = trim($this->middleName);
        $this->lastName = trim($this->lastName);

        $validated = $this->validate([
            'identityType' => ['required', Rule::in(['student', 'employee'])],
            'schoolId' => [
                'nullable',
                'string',
                'max:50',
                Rule::requiredIf($this->identityType === 'student'),
                Rule::prohibitedIf($this->identityType !== 'student'),
                Rule::unique('patient_identities', 'school_id')->ignore($this->editingIdentityId),
            ],
            'employeeId' => [
                'nullable',
                'string',
                'max:50',
                Rule::requiredIf($this->identityType === 'employee'),
                Rule::prohibitedIf($this->identityType !== 'employee'),
                Rule::unique('patient_identities', 'employee_id')->ignore($this->editingIdentityId),
            ],
            'firstName' => ['required', 'string', 'max:100'],
            'middleName' => ['nullable', 'string', 'max:100'],
            'lastName' => ['required', 'string', 'max:100'],
            'dateOfBirth' => ['nullable', 'date', 'before_or_equal:'.ClinicTime::today()->toDateString()],
            'program' => [
                'nullable',
                'string',
                'max:150',
                Rule::prohibitedIf($this->identityType !== 'student'),
            ],
            'yearLevel' => [
                'nullable',
                'string',
                'max:50',
                Rule::prohibitedIf($this->identityType !== 'student'),
            ],
            'department' => [
                'nullable',
                'string',
                'max:150',
                Rule::prohibitedIf($this->identityType !== 'employee'),
            ],
            'position' => [
                'nullable',
                'string',
                'max:150',
                Rule::prohibitedIf($this->identityType !== 'employee'),
            ],
            'identityVerified' => ['nullable', 'boolean'],
        ]);

        $attributes = [
            'identity_type' => $validated['identityType'],
            'school_id' => $validated['schoolId'] ?: null,
            'employee_id' => $validated['employeeId'] ?: null,
            'first_name' => $validated['firstName'],
            'middle_name' => $validated['middleName'] ?: null,
            'last_name' => $validated['lastName'],
            'date_of_birth' => $validated['dateOfBirth'] ?: null,
            'program' => $validated['program'] ?: null,
            'year_level' => $validated['yearLevel'] ?: null,
            'department' => $validated['department'] ?: null,
            'position' => $validated['position'] ?: null,
        ];

        $identity = DB::transaction(function () use ($attributes, $events): Identity {
            if ($this->editingIdentityId !== null) {
                $identity = Identity::query()->lockForUpdate()->findOrFail($this->editingIdentityId);
                $identity->fill($attributes);
                $identity->forceFill([
                    'updated_by_user_id' => auth()->id(),
                    'identity_verified_at' => now(),
                    'identity_verified_by_user_id' => auth()->id(),
                ])->save();
                $events->record(
                    SecurityEvent::IDENTITY_UPDATED,
                    actor: auth()->user(),
                    subject: (string) $identity->id,
                    metadata: ['source' => 'identity_tracker'],
                );

                return $identity;
            }

            $identity = new Identity($attributes);
            $identity->forceFill([
                'created_by_user_id' => auth()->id(),
                'updated_by_user_id' => auth()->id(),
                'identity_verified_at' => now(),
                'identity_verified_by_user_id' => auth()->id(),
            ])->save();
            $events->record(
                SecurityEvent::IDENTITY_UPDATED,
                actor: auth()->user(),
                subject: (string) $identity->id,
                metadata: ['source' => 'identity_tracker'],
            );

            return $identity;
        });

        session()->flash(
            'status',
            $this->editingIdentityId === null
                ? 'Identity record '.$identity->id.' was created.'
                : 'Identity details were updated.',
        );

        $this->resetForm();
        $this->resetPage();
    }

    public function cancelForm(): void
    {
        $this->resetForm();
    }

    public function openDuplicateResolver(): void
    {
        $this->authorizeDuplicateManagement();
        $groups = $this->findDuplicateGroups();

        if ($groups === []) {
            session()->flash('status', 'No possible duplicate student or employee identifiers were found.');

            return;
        }

        $this->showDuplicateResolver = true;
        $this->showDuplicateReview = false;
        $this->duplicateKeepIds = array_fill_keys(array_keys($groups), '');
        $this->reviewedDuplicateSelectionSignature = null;
        $this->resetValidation();
    }

    public function reviewDuplicateResolution(): void
    {
        $this->authorizeDuplicateManagement();
        $groups = $this->findDuplicateGroups();
        $keepIds = $this->selectedDuplicateKeepIds($groups);

        if ($keepIds === null) {
            return;
        }

        $this->reviewedDuplicateSelectionSignature = $this->duplicateSelectionSignature($groups, $keepIds);
        $this->showDuplicateReview = true;
    }

    public function resolveDuplicates(SecurityEventRecorder $events): void
    {
        $actor = $this->authorizeDuplicateManagement();

        if (! $this->showDuplicateReview || $this->reviewedDuplicateSelectionSignature === null) {
            $this->addError('duplicateResolution', 'Review the records to keep and remove before confirming deletion.');

            return;
        }

        try {
            $result = DB::transaction(function () use ($actor, $events): array {
                $groups = $this->findDuplicateGroups();
                $keepIds = $this->selectedDuplicateKeepIds($groups);

                if ($keepIds === null
                    || ! hash_equals(
                        $this->reviewedDuplicateSelectionSignature,
                        $this->duplicateSelectionSignature($groups, $keepIds),
                    )) {
                    return ['stale' => true];
                }

                $recordIds = array_values(array_unique(array_merge(
                    ...array_column($groups, 'record_ids'),
                )));
                $identities = Identity::query()
                    ->whereIn('id', $recordIds)
                    ->withCount(['requirements', 'requirementHistories'])
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');
                $lockedGroups = $this->findDuplicateGroups();
                $lockedKeepIds = $this->selectedDuplicateKeepIds($lockedGroups);

                if ($lockedKeepIds === null
                    || ! hash_equals(
                        $this->reviewedDuplicateSelectionSignature,
                        $this->duplicateSelectionSignature($lockedGroups, $lockedKeepIds),
                    )
                    || $identities->count() !== count($recordIds)) {
                    return ['stale' => true];
                }

                $deletionTargets = [];
                $recordsBlocked = 0;
                foreach ($lockedGroups as $groupKey => $group) {
                    foreach ($group['record_ids'] as $recordId) {
                        if ($recordId === $lockedKeepIds[$groupKey]) {
                            continue;
                        }

                        $identity = $identities->get($recordId);

                        if ($identity === null || $this->hasProtectedRecords($identity)) {
                            $recordsBlocked++;

                            continue;
                        }

                        $deletionTargets[] = $identity;
                    }
                }

                $removedByType = ['student' => 0, 'employee' => 0];
                foreach ($deletionTargets as $identity) {
                    if (! $identity->delete()) {
                        throw new RuntimeException('An identity record could not be deleted.');
                    }

                    $removedByType[$identity->identity_type]++;
                }

                $recordsRemoved = array_sum($removedByType);
                $events->record(
                    SecurityEvent::DUPLICATE_IDENTITIES_RESOLVED,
                    actor: $actor,
                    subject: 'duplicate-identity-resolution',
                    metadata: [
                        'source' => 'duplicate_resolution',
                        'records_removed' => $recordsRemoved,
                        'records_blocked' => $recordsBlocked,
                        'student_records_removed' => $removedByType['student'],
                        'employee_records_removed' => $removedByType['employee'],
                    ],
                );

                return [
                    'stale' => false,
                    'records_removed' => $recordsRemoved,
                    'records_blocked' => $recordsBlocked,
                    'student_records_removed' => $removedByType['student'],
                    'employee_records_removed' => $removedByType['employee'],
                ];
            });
        } catch (QueryException|RuntimeException $exception) {
            report($exception);
            $this->addError(
                'duplicateResolution',
                'No duplicate records were removed because a database or linked-record constraint prevented safe deletion. Refresh and review the groups again.',
            );

            return;
        }

        if ($result['stale']) {
            $this->showDuplicateReview = false;
            $this->reviewedDuplicateSelectionSignature = null;
            session()->flash('status', 'Duplicate records changed during review. No records were removed; review the current groups again.');

            return;
        }

        $this->closeDuplicateResolver();
        $this->resetPage();
        session()->flash(
            'status',
            "{$result['records_removed']} duplicate identity record(s) permanently removed; {$result['records_blocked']} linked duplicate(s) retained. This included {$result['student_records_removed']} student and {$result['employee_records_removed']} employee record(s).",
        );
    }

    public function closeDuplicateResolver(): void
    {
        $this->showDuplicateResolver = false;
        $this->showDuplicateReview = false;
        $this->duplicateKeepIds = [];
        $this->reviewedDuplicateSelectionSignature = null;
        $this->resetValidation();
    }

    public function render(): View
    {
        $canResolveDuplicates = auth()->user()?->isAdmin() ?? false;

        return view('livewire.patient-identity-tracker', [
            'identities' => $this->identityQuery()->paginate(10),
            'yearLevels' => User::STUDENT_YEAR_LEVELS,
            'canResolveDuplicates' => $canResolveDuplicates,
            'duplicateGroups' => $canResolveDuplicates && $this->showDuplicateResolver
                ? $this->findDuplicateGroups()
                : [],
        ]);
    }

    /**
     * @return array<string, array{
     *     type: string,
     *     label: string,
     *     identifier: string,
     *     records: Collection<int, Identity>,
     *     record_ids: list<int>
     * }>
     */
    private function findDuplicateGroups(): array
    {
        $definitions = [
            'student' => ['column' => 'school_id', 'label' => 'Student Number'],
            'employee' => ['column' => 'employee_id', 'label' => 'Employee Number'],
        ];
        $groups = [];

        foreach ($definitions as $identityType => $definition) {
            $identifierColumn = $definition['column'];
            $duplicateIdentifiers = Identity::query()
                ->where('identity_type', $identityType)
                ->whereNotNull($identifierColumn)
                ->whereRaw("TRIM({$identifierColumn}) <> ''")
                ->selectRaw("UPPER(TRIM({$identifierColumn}))")
                ->groupByRaw("UPPER(TRIM({$identifierColumn}))")
                ->havingRaw('COUNT(*) > 1');
            $records = Identity::query()
                ->where('identity_type', $identityType)
                ->whereNotNull($identifierColumn)
                ->whereRaw("TRIM({$identifierColumn}) <> ''")
                ->whereIn(DB::raw("UPPER(TRIM({$identifierColumn}))"), $duplicateIdentifiers)
                ->with(['patient:id,patient_number'])
                ->withCount(['requirements', 'requirementHistories'])
                ->orderBy('last_name')
                ->orderBy('first_name')
                ->orderBy('id')
                ->get([
                    'id',
                    'identity_type',
                    'school_id',
                    'employee_id',
                    'first_name',
                    'middle_name',
                    'last_name',
                    'date_of_birth',
                    'program',
                    'year_level',
                    'department',
                    'position',
                    'patient_id',
                ]);

            foreach ($records->groupBy(
                fn (Identity $identity): string => mb_strtoupper(trim((string) $identity->{$identifierColumn})),
            ) as $normalizedIdentifier => $identityRecords) {
                if ($identityRecords->count() < 2) {
                    continue;
                }

                foreach ($identityRecords as $identity) {
                    $warnings = [];

                    if ($identity->patient_id !== null) {
                        $patientNumber = $identity->patient?->patient_number;
                        $warnings[] = $patientNumber === null
                            ? 'Linked to a patient record; clinical and operational history must remain attached.'
                            : "Linked to patient {$patientNumber}; clinical and operational history must remain attached.";
                    }

                    if ($identity->requirements_count > 0 || $identity->requirement_histories_count > 0) {
                        $warnings[] = 'Has student requirement records or history.';
                    }

                    $identity->setAttribute('duplicate_protection_warnings', $warnings);
                }

                $groupKey = $identityType.'-'.hash('sha256', $normalizedIdentifier);
                $groups[$groupKey] = [
                    'type' => $identityType,
                    'label' => $definition['label'],
                    'identifier' => $normalizedIdentifier,
                    'records' => $identityRecords,
                    'record_ids' => array_map('intval', $identityRecords->modelKeys()),
                ];
            }
        }

        return $groups;
    }

    /**
     * @param  array<string, array{type: string, label: string, identifier: string, records: Collection<int, Identity>, record_ids: list<int>}>  $groups
     * @return array<string, int>|null
     */
    private function selectedDuplicateKeepIds(array $groups): ?array
    {
        $validated = $this->validate([
            'duplicateKeepIds' => ['required', 'array'],
            'duplicateKeepIds.*' => ['required', 'integer', 'distinct', 'min:1'],
        ]);
        $selectedKeepIds = $validated['duplicateKeepIds'];

        if (array_diff_key($groups, $selectedKeepIds) !== []
            || array_diff_key($selectedKeepIds, $groups) !== []) {
            $this->addError('duplicateKeepIds', 'Select exactly one record to keep in every duplicate group.');

            return null;
        }

        $keepIds = [];
        foreach ($groups as $groupKey => $group) {
            $keepId = (int) $selectedKeepIds[$groupKey];

            if (! in_array($keepId, $group['record_ids'], true)) {
                $this->addError("duplicateKeepIds.{$groupKey}", 'Select a record from this duplicate group to keep.');

                return null;
            }

            $keepIds[$groupKey] = $keepId;
        }

        return $keepIds;
    }

    /**
     * @param  array<string, array{type: string, label: string, identifier: string, records: Collection<int, Identity>, record_ids: list<int>}>  $groups
     * @param  array<string, int>  $keepIds
     */
    private function duplicateSelectionSignature(array $groups, array $keepIds): string
    {
        $selection = [];

        foreach ($groups as $groupKey => $group) {
            $recordIds = $group['record_ids'];
            sort($recordIds, SORT_NUMERIC);
            $selection[$groupKey] = [
                'record_ids' => $recordIds,
                'keep_id' => $keepIds[$groupKey],
            ];
        }

        ksort($selection);

        return hash('sha256', json_encode($selection, JSON_THROW_ON_ERROR));
    }

    private function hasProtectedRecords(Identity $identity): bool
    {
        return $identity->patient_id !== null
            || $identity->requirements_count > 0
            || $identity->requirement_histories_count > 0;
    }

    private function authorizeDuplicateManagement(): User
    {
        $user = auth()->user();

        abort_unless(
            $user instanceof User && $user->hasWorkspaceAccess() && $user->isAdmin(),
            403,
        );

        return $user;
    }

    private function identityQuery(): Builder
{
    $search = trim($this->search);

    $query = Identity::query()
        ->when(
            in_array($this->typeFilter, ['student', 'employee'], true),
            fn (Builder $query) => $query->where('identity_type', $this->typeFilter),
        )
        ->when(trim($this->programFilter) !== '', fn (Builder $q) => $q->where('program', trim($this->programFilter)))
        ->when(trim($this->yearLevelFilter) !== '', fn (Builder $q) => $q->where('year_level', trim($this->yearLevelFilter)))
        ->when($search !== '', function (Builder $query) use ($search): void {
            $likeSearch = '%'.$search.'%';

            $query->where(function (Builder $query) use ($likeSearch): void {
                $query->where('school_id', 'like', $likeSearch)
                    ->orWhere('employee_id', 'like', $likeSearch)
                    ->orWhere('first_name', 'like', $likeSearch)
                    ->orWhere('middle_name', 'like', $likeSearch)
                    ->orWhere('last_name', 'like', $likeSearch);
            });
        })
        ->with(['patient:id,patient_number', 'identityVerifiedBy:id,name']);

    return match ($this->sortBy) {
        'name_desc' => $query->orderByDesc('last_name')->orderByDesc('first_name')->orderByDesc('id'),
        'newest' => $query->orderByDesc('created_at')->orderByDesc('id'),
        'oldest' => $query->orderBy('created_at')->orderBy('id'),
        'school_id_asc' => $query->orderByRaw('COALESCE(school_id, employee_id) ASC')->orderBy('last_name'),
        default => $query->orderBy('last_name')->orderBy('first_name')->orderBy('id'),
    };
}


    private function resetForm(): void
    {
        $this->reset(
            'editingIdentityId',
            'identityType',
            'schoolId',
            'employeeId',
            'firstName',
            'middleName',
            'lastName',
            'dateOfBirth',
            'program',
            'yearLevel',
            'department',
            'position',
            'identityVerified',
        );
        $this->identityType = 'student';
        $this->showForm = false;
        $this->resetValidation();
    }
}
