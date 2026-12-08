<?php

namespace App\Livewire;

use App\Livewire\Concerns\AuthorizesClinicStaff;
use App\Models\PatientIdentity as Identity;
use App\Models\SecurityEvent;
use App\Models\StudentRequirementHistory;
use App\Models\User;
use App\Services\SecurityEventRecorder;
use App\Support\ClinicTime;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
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

    public string $typeFilter = 'all';

    public bool $showForm = false;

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

    public string $section = '';

    public string $department = '';

    public string $position = '';

    public bool $identityVerified = false;

    /**
     * @var list<int|string>
     */
    public array $selectedIdentityIds = [];

    public bool $selectAllOnPage = false;

    public bool $showDuplicateResolution = false;

    public bool $showDuplicateConfirmation = false;

    /**
     * @var array<string, int|string>
     */
    public array $duplicateKeepSelections = [];

    public function updatedSearch(): void
    {
        $this->resetPage();
        $this->clearSelection();
    }

    public function updatedTypeFilter(): void
    {
        $this->resetPage();
        $this->clearSelection();
    }

    public function updatedPage(int $page): void
    {
        $this->clearSelection();
    }

    public function updatedSelectAllOnPage(): void
    {
        $this->selectedIdentityIds = $this->selectAllOnPage
            ? $this->identityQuery()->paginate(10)->getCollection()->modelKeys()
            : [];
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
            $this->section = '';
        }

        $this->resetValidation([
            'schoolId',
            'employeeId',
            'program',
            'yearLevel',
            'section',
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
        $this->section = $identity->section ?? '';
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
                Rule::requiredIf($this->identityType === 'student'),
                Rule::prohibitedIf($this->identityType !== 'student'),
                Rule::in(User::STUDENT_YEAR_LEVELS),
            ],
            'section' => [
                'nullable',
                'string',
                'max:100',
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
            'identityVerified' => ['accepted'],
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
            'section' => $validated['section'] ?: null,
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

    public function bulkVerify(SecurityEventRecorder $events): void
    {
        $validated = $this->validate([
            'selectedIdentityIds' => ['required', 'array', 'min:1', 'max:500'],
            'selectedIdentityIds.*' => ['required', 'integer', 'distinct', 'min:1'],
        ]);
        $ids = array_map('intval', $validated['selectedIdentityIds']);
        $result = DB::transaction(function () use ($ids, $events): array {
            $identities = Identity::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            $verified = 0;
            $skipped = 0;

            foreach ($identities as $identity) {
                if ($identity->identity_verified_at !== null) {
                    $skipped++;

                    continue;
                }

                $identity->forceFill([
                    'identity_verified_at' => now(),
                    'identity_verified_by_user_id' => auth()->id(),
                    'updated_by_user_id' => auth()->id(),
                ])->save();
                $events->record(
                    SecurityEvent::IDENTITY_UPDATED,
                    actor: auth()->user(),
                    subject: (string) $identity->id,
                    metadata: ['source' => 'identity_tracker_bulk_verify'],
                );
                $verified++;
            }

            return [
                'verified' => $verified,
                'skipped' => $skipped,
                'failed' => count($ids) - $identities->count(),
            ];
        });

        $this->clearSelection();
        session()->flash(
            'status',
            "Bulk verification complete: {$result['verified']} verified, {$result['skipped']} already verified, {$result['failed']} missing or failed.",
        );
    }

    public function bulkDelete(SecurityEventRecorder $events): void
    {
        $validated = $this->validate([
            'selectedIdentityIds' => ['required', 'array', 'min:1', 'max:500'],
            'selectedIdentityIds.*' => ['required', 'integer', 'distinct', 'min:1'],
        ]);
        $ids = array_map('intval', $validated['selectedIdentityIds']);
        $result = DB::transaction(function () use ($ids, $events): array {
            $identities = Identity::query()
                ->whereIn('id', $ids)
                ->withCount('requirements')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $identitiesWithHistory = StudentRequirementHistory::query()
                ->whereIn('patient_identity_id', $identities->keys())
                ->distinct()
                ->pluck('patient_identity_id')
                ->map(static fn (int|string $identityId): int => (int) $identityId)
                ->all();
            $counts = [
                'deleted' => 0,
                'blocked' => 0,
                'failed' => 0,
                'missing' => count($ids) - $identities->count(),
            ];

            foreach ($ids as $id) {
                $identity = $identities->get($id);

                if ($identity === null) {
                    continue;
                }

                if ($identity->requirements_count > 0 || in_array($identity->id, $identitiesWithHistory, true)) {
                    $counts['blocked']++;

                    continue;
                }

                try {
                    $deleted = DB::transaction(function () use ($identity, $events): bool {
                        if (! $identity->delete()) {
                            return false;
                        }

                        $events->record(
                            SecurityEvent::IDENTITY_UPDATED,
                            actor: auth()->user(),
                            subject: (string) $identity->id,
                            metadata: ['source' => 'identity_tracker_bulk_delete'],
                        );

                        return true;
                    });
                } catch (QueryException $exception) {
                    report($exception);
                    $counts['failed']++;

                    continue;
                }

                if ($deleted) {
                    $counts['deleted']++;
                } else {
                    report(new RuntimeException('Identity deletion was prevented by a model event.'));
                    $counts['failed']++;
                }
            }

            return $counts;
        });

        $this->clearSelection();
        $this->resetPage();
        session()->flash(
            'status',
            "Bulk identity deletion complete: {$result['deleted']} deleted, {$result['blocked']} retained because linked student records exist, {$result['failed']} failed, and {$result['missing']} missing. Patient charts and clinical records were not deleted.",
        );
    }

    public function openDuplicateResolution(): void
    {
        $this->authorizeDuplicateResolution();
        $this->showDuplicateResolution = true;
        $this->showDuplicateConfirmation = false;
        $this->duplicateKeepSelections = [];
    }

    public function reviewDuplicateResolution(): void
    {
        $this->authorizeDuplicateResolution();
        $this->validatedDuplicateGroups();
        $this->showDuplicateConfirmation = true;
    }

    public function cancelDuplicateReview(): void
    {
        $this->authorizeDuplicateResolution();
        $this->showDuplicateConfirmation = false;
    }

    public function closeDuplicateResolution(): void
    {
        $this->authorizeDuplicateResolution();
        $this->showDuplicateResolution = false;
        $this->showDuplicateConfirmation = false;
        $this->duplicateKeepSelections = [];
        $this->resetValidation();
    }

    public function confirmDuplicateResolution(SecurityEventRecorder $events): void
    {
        $this->authorizeDuplicateResolution();
        abort_unless($this->showDuplicateConfirmation, 403);
        $groups = $this->validatedDuplicateGroups();
        $groupIds = collect($groups)->flatMap(
            fn (array $group): array => $group['records']->pluck('id')->all(),
        )->unique()->values()->all();
        $keepSelections = array_map('intval', $this->duplicateKeepSelections);

        $result = DB::transaction(function () use ($groups, $groupIds, $keepSelections, $events): array {
            $identities = Identity::query()
                ->whereIn('id', $groupIds)
                ->withCount(['patient', 'requirements', 'requirementHistories'])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $currentGroups = $this->findDuplicateGroups($identities->values());

            foreach ($groups as $groupKey => $group) {
                $currentGroup = $currentGroups[$groupKey] ?? null;

                if ($currentGroup === null
                    || $currentGroup['records']->pluck('id')->all() !== $group['records']->pluck('id')->all()) {
                    throw ValidationException::withMessages([
                        'duplicateKeepSelections' => 'The duplicate records changed. Review the current groups before confirming.',
                    ]);
                }
            }

            $recordsToRemove = collect($groups)->flatMap(
                fn (array $group, string $key): Collection => $group['records']
                    ->reject(fn (Identity $identity): bool => $identity->id === $keepSelections[$key]),
            )->unique('id')->values();

            $blocked = $recordsToRemove->filter(function (Identity $identity): bool {
                return $identity->patient()->lockForUpdate()->exists()
                    || $identity->requirements()->lockForUpdate()->exists()
                    || $identity->requirementHistories()->lockForUpdate()->exists();
            });

            if ($blocked->isNotEmpty()) {
                $events->record(
                    SecurityEvent::DUPLICATE_IDENTITIES_RESOLVED,
                    actor: auth()->user(),
                    subject: 'identity-duplicate-resolution',
                    metadata: [
                        'source' => 'identity_duplicate_resolution',
                        'records_removed' => 0,
                        'records_blocked' => $blocked->count(),
                        'student_records_removed' => 0,
                        'employee_records_removed' => 0,
                    ],
                );

                return ['removed' => 0, 'blocked' => $blocked->count()];
            }

            $studentRemoved = 0;
            $employeeRemoved = 0;

            foreach ($recordsToRemove as $identity) {
                if (! $identity->delete()) {
                    throw new RuntimeException('An identity record could not be deleted; the duplicate resolution was rolled back.');
                }

                if ($identity->identity_type === 'student') {
                    $studentRemoved++;
                } else {
                    $employeeRemoved++;
                }
            }

            $removed = $recordsToRemove->count();
            $events->record(
                SecurityEvent::DUPLICATE_IDENTITIES_RESOLVED,
                actor: auth()->user(),
                subject: 'identity-duplicate-resolution',
                metadata: [
                    'source' => 'identity_duplicate_resolution',
                    'records_removed' => $removed,
                    'records_blocked' => 0,
                    'student_records_removed' => $studentRemoved,
                    'employee_records_removed' => $employeeRemoved,
                ],
            );

            return ['removed' => $removed, 'blocked' => 0];
        }, 5);

        $this->clearSelection();
        $this->resetPage();
        $this->showDuplicateConfirmation = false;

        if ($result['blocked'] > 0) {
            session()->flash(
                'status',
                "{$result['blocked']} selected duplicate record(s) have linked patient or student records and were retained. No duplicate records were deleted.",
            );

            return;
        }

        $this->showDuplicateResolution = false;
        $this->duplicateKeepSelections = [];
        session()->flash('status', "{$result['removed']} duplicate identity record(s) were permanently removed. Retained records and linked operational data were preserved.");
    }

    public function render(): View
    {
        return view('livewire.patient-identity-tracker', [
            'identities' => $this->identityQuery()->paginate(10),
            'yearLevels' => User::STUDENT_YEAR_LEVELS,
            'duplicateGroups' => $this->canResolveDuplicates() && $this->showDuplicateResolution
                ? $this->findDuplicateGroups()
                : [],
        ]);
    }

    /**
     * @return array<string, array{type: string, criterion: string, records: Collection<int, Identity>}>
     */
    private function findDuplicateGroups(?Collection $identities = null): array
    {
        $identities ??= Identity::query()
            ->withCount(['patient', 'requirements', 'requirementHistories'])
            ->orderBy('id')
            ->get();
        $buckets = [];

        foreach ($identities as $identity) {
            $type = $identity->identity_type;
            $identifier = trim((string) ($type === 'student' ? $identity->school_id : $identity->employee_id));

            if ($identifier !== '') {
                $bucketKey = $type.'|identifier|'.strtolower($identifier);
                $criterion = $type === 'student' ? 'Student number' : 'Employee number';
            } elseif ($identity->date_of_birth !== null) {
                $name = strtolower(trim(implode(' ', array_filter([
                    $identity->first_name,
                    $identity->middle_name,
                    $identity->last_name,
                ]))));
                $bucketKey = $type.'|name-dob|'.$name.'|'.$identity->date_of_birth->toDateString();
                $criterion = 'Matching name and date of birth (identifier unavailable)';
            } else {
                continue;
            }

            $buckets[$bucketKey]['type'] = $type;
            $buckets[$bucketKey]['criterion'] = $criterion;
            $buckets[$bucketKey]['records'][] = $identity;
        }

        $duplicateGroups = [];

        foreach ($buckets as $bucket) {
            if (count($bucket['records']) < 2) {
                continue;
            }

            $records = collect($bucket['records'])->sortBy('id')->values();
            $groupKey = $bucket['type'].'-'.implode('-', $records->pluck('id')->all());
            $duplicateGroups[$groupKey] = [
                'type' => $bucket['type'],
                'criterion' => $bucket['criterion'],
                'records' => $records,
            ];
        }

        return $duplicateGroups;
    }

    /**
     * @return array<string, array{type: string, criterion: string, records: Collection<int, Identity>}>
     */
    private function validatedDuplicateGroups(): array
    {
        $groups = $this->findDuplicateGroups();

        if ($groups === []) {
            throw ValidationException::withMessages([
                'duplicateKeepSelections' => 'No duplicate identity groups are currently available to resolve.',
            ]);
        }

        $rules = [];

        foreach ($groups as $key => $group) {
            $rules["duplicateKeepSelections.{$key}"] = [
                'required',
                'integer',
                Rule::in($group['records']->pluck('id')->all()),
            ];
        }

        $this->validate($rules);

        return $groups;
    }

    private function authorizeDuplicateResolution(): void
    {
        abort_unless($this->canResolveDuplicates(), 403);
    }

    private function canResolveDuplicates(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    private function identityQuery(): Builder
    {
        $search = trim($this->search);

        return Identity::query()
            ->when(
                in_array($this->typeFilter, ['student', 'employee'], true),
                fn (Builder $query) => $query->where('identity_type', $this->typeFilter),
            )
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
            ->with(['patient:id,patient_number', 'identityVerifiedBy:id,name'])
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('id');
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
            'section',
            'department',
            'position',
            'identityVerified',
        );
        $this->identityType = 'student';
        $this->showForm = false;
        $this->resetValidation();
    }

    private function clearSelection(): void
    {
        $this->selectedIdentityIds = [];
        $this->selectAllOnPage = false;
    }
}
