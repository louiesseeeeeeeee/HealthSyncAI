<div class="healthsync-dashboard">
    @include('livewire.partials.clinical-navigation', ['active' => 'patients'])

    <main class="main-content">
        @include('livewire.partials.workspace-topbar', ['section' => 'Clinic / Patient records'])

        <div class="page-heading">
            <div>
                <h2>EHR Profile</h2>
                <p>{{ $profilePatient->patient_number }} · {{ $profilePatient->full_name }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @if ($profilePatient->identity?->identity_type === 'student' && $profilePatient->identity->identity_verified_at)
                    <a class="small-outline-button" href="{{ route('student-clinic-records', $profilePatient) }}">Student clinic records</a>
                @endif
                <a class="small-outline-button" href="{{ route('patients') }}">Back to Patients</a>
            </div>
        </div>

        @if (session()->has('status'))
            <p class="clinical-notice" role="status">{{ session('status') }}</p>
        @endif

        <section class="directory-panel">
            <div class="panel-heading">
                <div>
                    <strong>Patient information</strong>
                    <small>Linked appointments {{ $profilePatient->appointments_count }} · records {{ $profilePatient->medical_records_count }}</small>
                </div>
                <a href="{{ route('patients.qr', $profilePatient) }}" target="_blank" rel="noopener">Open patient QR</a>
            </div>
            <div class="clinical-form">
                <img
                    src="{{ route('patients.qr', $profilePatient) }}"
                    width="160"
                    height="160"
                    alt="QR code for patient {{ $profilePatient->patient_number }}"
                >
                <p>This signed QR opens a check-in form with this patient’s saved details prefilled. Patients may update contact details for the visit; clinic staff review the submission before queue registration.</p>
                <p class="text-xs text-slate-500">Share this patient-specific link only with the patient.</p>
                <div class="clinical-form-grid">
                    <div><strong>Date of birth</strong><p>{{ $profilePatient->date_of_birth?->format('M j, Y') ?? 'Not recorded' }}</p></div>
                    <div><strong>Student / employee ID</strong><p>{{ $profilePatient->identity?->school_id ?: ($profilePatient->identity?->employee_id ?: 'Not linked') }}</p></div>
                    <div><strong>Gender</strong><p>{{ $profilePatient->gender ?? 'Not recorded' }}</p></div>
                    <div><strong>Contact</strong><p>{{ $profilePatient->phone ?? 'Not recorded' }}{{ $profilePatient->email ? ' · '.$profilePatient->email : '' }}</p></div>
                    <div><strong>Address</strong><p>{{ $profilePatient->address ?? 'Not recorded' }}</p></div>
                    <div><strong>Blood type</strong><p>{{ $profilePatient->blood_type ?? 'Not recorded' }}</p></div>
                    <div><strong>Allergies</strong><p>{{ $profilePatient->allergies ?? 'None recorded' }}</p></div>
                    <div><strong>Medical history</strong><p>{{ $profilePatient->medical_history ?? 'Not recorded' }}</p></div>
                    <div><strong>Family history</strong><p>{{ $profilePatient->family_history ?? 'Not recorded' }}</p></div>
                    <div><strong>Emergency contact</strong><p>{{ $profilePatient->emergency_contact_name ?? 'Not recorded' }}{{ $profilePatient->emergency_contact_relationship ? ' · '.$profilePatient->emergency_contact_relationship : '' }}</p></div>
                    <div><strong>Emergency phone</strong><p>{{ $profilePatient->emergency_contact_phone ?? 'Not recorded' }}</p></div>
                    <div class="clinical-form-wide"><strong>Remarks</strong><p class="whitespace-pre-line break-words">{{ $profilePatient->remarks ?: 'No remarks recorded' }}</p></div>
                    <div><strong>Height</strong><p>{{ $profilePatient->height_cm !== null ? $profilePatient->height_cm.' cm' : 'Not recorded' }}</p></div>
                    <div><strong>Weight</strong><p>{{ $profilePatient->weight_kg !== null ? $profilePatient->weight_kg.' kg' : 'Not recorded' }}</p></div>
                    <div><strong>BMI</strong><p>{{ $profilePatient->bmi ?? 'Not recorded' }}</p></div>
                    <div><strong>Blood pressure</strong><p>{{ $profilePatient->blood_pressure ?? 'Not recorded' }}</p></div>
                    <div><strong>Temperature</strong><p>{{ $profilePatient->temperature_c !== null ? $profilePatient->temperature_c.' C' : 'Not recorded' }}</p></div>
                    <div><strong>Pulse</strong><p>{{ $profilePatient->pulse_rate !== null ? $profilePatient->pulse_rate.' bpm' : 'Not recorded' }}</p></div>
                    <div><strong>Respiratory rate</strong><p>{{ $profilePatient->respiratory_rate !== null ? $profilePatient->respiratory_rate.' breaths/min' : 'Not recorded' }}</p></div>
                    <div><strong>Oxygen saturation</strong><p>{{ $profilePatient->oxygen_saturation !== null ? $profilePatient->oxygen_saturation.'%' : 'Not recorded' }}</p></div>
                </div>
            </div>
        </section>

        <section class="directory-panel">
            <div class="panel-heading">
                <div>
                    <strong>Patient referrals</strong>
                    <small>Record and review referrals connected to this patient.</small>
                </div>
                <span class="record-count">{{ $profilePatient->referrals->count() }} records</span>
            </div>
            <form class="clinical-form" wire:submit="recordReferral">
                <div class="clinical-form-grid">
                    <label>Referred to
                        <input type="text" wire:model="referralDestination" maxlength="150" required>
                        @error('referralDestination') <small class="clinical-error">{{ $message }}</small> @enderror
                    </label>
                    <label>Specialty
                        <input type="text" wire:model="referralSpecialty" maxlength="150">
                        @error('referralSpecialty') <small class="clinical-error">{{ $message }}</small> @enderror
                    </label>
                    <label>Date referred
                        <input type="date" wire:model="referralDate" required>
                        @error('referralDate') <small class="clinical-error">{{ $message }}</small> @enderror
                    </label>
                    <label class="clinical-form-wide">Reason
                        <textarea wire:model="referralReason" rows="2" maxlength="5000"></textarea>
                        @error('referralReason') <small class="clinical-error">{{ $message }}</small> @enderror
                    </label>
                    <label class="clinical-form-wide">Notes
                        <textarea wire:model="referralNotes" rows="2" maxlength="5000"></textarea>
                        @error('referralNotes') <small class="clinical-error">{{ $message }}</small> @enderror
                    </label>
                </div>
                <div class="clinical-form-actions">
                    <button class="primary-button" type="submit">Add referral</button>
                </div>
            </form>
            <div class="clinical-form">
                @forelse ($profilePatient->referrals as $referral)
                    <article wire:key="referral-{{ $referral->id }}" class="rounded-xl border border-slate-200 p-4">
                        <strong>{{ $referral->referred_to }}</strong>
                        {{ $referral->specialty ? ' · '.$referral->specialty : '' }}
                        <p>{{ $referral->referred_at->format('M j, Y') }} · {{ ucfirst($referral->status) }}</p>
                        @if ($referral->reason)
                            <p>{{ $referral->reason }}</p>
                        @endif
                        @if ($referral->notes)
                            <p>{{ $referral->notes }}</p>
                        @endif
                        @if ($referral->recordedBy)
                            <small>Recorded by {{ $referral->recordedBy->name }}</small>
                        @endif
                    </article>
                @empty
                    <p>No referral records yet.</p>
                @endforelse
            </div>
        </section>

        <section class="directory-panel">
            <div class="panel-heading">
                <div>
                    <strong>Vaccination records</strong>
                    <small>Add and review vaccination records linked to this patient.</small>
                </div>
                <span class="record-count">{{ $profilePatient->vaccinations->count() }} records</span>
            </div>
            <form class="clinical-form" wire:submit="recordVaccination">
                <div class="clinical-form-grid">
                    <label>Vaccine category
                        <select wire:model.live="vaccineCategory" required>
                            <option value="">Select a category</option>
                            @foreach ($vaccineCategories as $vaccineCategoryOption)
                                <option value="{{ $vaccineCategoryOption }}">{{ $vaccineCategoryOption }}</option>
                            @endforeach
                        </select>
                        @error('vaccineCategory') <small class="clinical-error">{{ $message }}</small> @enderror
                    </label>
                    @if ($vaccineCategory === 'COVID-19')
                        <label>COVID-19 brand
                            <select wire:model="vaccineCovidBrand" required>
                                <option value="">Select a brand</option>
                                @foreach ($covidBrands as $covidBrandOption)
                                    <option value="{{ $covidBrandOption }}">{{ $covidBrandOption }}</option>
                                @endforeach
                            </select>
                            @error('vaccineCovidBrand') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                    @elseif ($vaccineCategory === 'Other')
                        <label>Other vaccine type
                            <select wire:model="vaccineOtherType" required>
                                <option value="">Select a vaccine type</option>
                                @foreach ($otherVaccineTypes as $otherVaccineTypeOption)
                                    <option value="{{ $otherVaccineTypeOption }}">{{ $otherVaccineTypeOption }}</option>
                                @endforeach
                            </select>
                            @error('vaccineOtherType') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                    @endif
                    <label>Vaccine
                        <input type="text" wire:model="vaccineName" maxlength="150" required>
                        @error('vaccineName') <small class="clinical-error">{{ $message }}</small> @enderror
                    </label>
                    <label>Dose
                        <input type="text" wire:model="vaccineDose" maxlength="100">
                        @error('vaccineDose') <small class="clinical-error">{{ $message }}</small> @enderror
                    </label>
                    <label>Date administered
                        <input type="date" wire:model="vaccineAdministeredAt" required>
                        @error('vaccineAdministeredAt') <small class="clinical-error">{{ $message }}</small> @enderror
                    </label>
                    <div class="flex items-end text-sm text-slate-600">
                        Administered by <strong class="ml-1">{{ auth()->user()->name }}</strong>
                    </div>
                    <label>Lot number
                        <input type="text" wire:model="vaccineLotNumber" maxlength="100">
                        @error('vaccineLotNumber') <small class="clinical-error">{{ $message }}</small> @enderror
                    </label>
                    <label class="clinical-form-wide">Notes
                        <textarea wire:model="vaccineNotes" rows="2" maxlength="5000"></textarea>
                        @error('vaccineNotes') <small class="clinical-error">{{ $message }}</small> @enderror
                    </label>
                </div>
                <div class="clinical-form-actions">
                    <button class="primary-button" type="submit">Add vaccination</button>
                </div>
            </form>
            <div class="clinical-form">
                @forelse ($profilePatient->vaccinations as $vaccination)
                    <p wire:key="vaccination-{{ $vaccination->id }}">
                        <strong>{{ $vaccination->vaccine_name }}</strong>
                        {{ $vaccination->vaccine_category ? ' · '.$vaccination->vaccine_category : '' }}
                        {{ $vaccination->covid_brand ? ' · '.$vaccination->covid_brand : '' }}
                        {{ $vaccination->other_vaccine_type ? ' · '.$vaccination->other_vaccine_type : '' }}
                        {{ $vaccination->dose ? ' · '.$vaccination->dose : '' }}
                        · {{ $vaccination->administered_at->format('M j, Y') }}
                        {{ $vaccination->administered_by ? ' · '.$vaccination->administered_by : '' }}
                        {{ $vaccination->lot_number ? ' · Lot '.$vaccination->lot_number : '' }}
                        {{ $vaccination->recordedBy ? ' · Recorded by '.$vaccination->recordedBy->name : '' }}
                        {{ $vaccination->notes ? ' · '.$vaccination->notes : '' }}
                    </p>
                @empty
                    <p>No vaccination records yet.</p>
                @endforelse
            </div>
        </section>

        <section class="directory-panel">
            <div class="panel-heading">
                <div>
                    <strong>Consent decision history</strong>
                    <small>Record the consent topic, decision, time, and responsible staff member.</small>
                </div>
                <span class="record-count">{{ $profilePatient->consents->count() }} records</span>
            </div>
            <p class="px-5 pt-4 text-xs leading-5 text-slate-500">This history records the documented decision; it does not store a signed document.</p>
            <form class="clinical-form" wire:submit="recordConsent">
                <div class="clinical-form-grid">
                    <label>Consent type
                        <select wire:model="consentType" required>
                            <option value="">Select a consent topic</option>
                            <option value="Treatment">Treatment</option>
                            <option value="Privacy notice">Privacy notice</option>
                            <option value="Telehealth">Telehealth</option>
                            <option value="Release of information">Release of information</option>
                            <option value="Other">Other</option>
                        </select>
                        @error('consentType') <small class="clinical-error">{{ $message }}</small> @enderror
                    </label>
                    <label>Decision
                        <select wire:model="consentStatus" required>
                            <option value="granted">Granted</option>
                            <option value="declined">Declined</option>
                            <option value="revoked">Revoked</option>
                        </select>
                        @error('consentStatus') <small class="clinical-error">{{ $message }}</small> @enderror
                    </label>
                    <label>Recorded at
                        <input type="datetime-local" wire:model="consentRecordedAt" required>
                        @error('consentRecordedAt') <small class="clinical-error">{{ $message }}</small> @enderror
                    </label>
                    <label class="clinical-form-wide">Notes
                        <textarea wire:model="consentNotes" rows="2" maxlength="5000"></textarea>
                        @error('consentNotes') <small class="clinical-error">{{ $message }}</small> @enderror
                    </label>
                </div>
                <div class="clinical-form-actions">
                    <button class="primary-button" type="submit">Record consent decision</button>
                </div>
            </form>
            <div class="consent-history-list">
                @forelse ($profilePatient->consents as $consent)
                    <article wire:key="consent-{{ $consent->id }}" class="consent-history-entry">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <strong>{{ $consent->consent_type }}</strong>
                            <span @class([
                                'consent-decision',
                                'consent-granted' => $consent->status === 'granted',
                                'consent-declined' => $consent->status === 'declined',
                                'consent-revoked' => $consent->status === 'revoked',
                            ])>{{ ucfirst($consent->status) }}</span>
                        </div>
                        <p>{{ $consent->recorded_at->format('M j, Y g:i A') }} · Recorded by {{ $consent->recordedBy?->name ?? 'Staff member unavailable' }}</p>
                        @if ($consent->notes)
                            <p>{{ $consent->notes }}</p>
                        @endif
                    </article>
                @empty
                    <p>No consent decisions recorded.</p>
                @endforelse
            </div>
        </section>
    </main>
</div>
