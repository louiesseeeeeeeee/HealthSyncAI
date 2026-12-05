<?php

namespace App\Livewire;

use App\Models\Appointment;
use App\Models\User;
use App\Services\WorkflowIntentClassifier;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Component;

class WorkflowAssistant extends Component
{
    public bool $isOpen = false;

    public string $question = '';

    public string $answer = '';

    public ?string $destinationRoute = null;

    /**
     * @var list<array{name: string, time: string, appointment_type: string}>
     */
    public array $scheduledAppointments = [];

    public function mount(): void
    {
        $this->authorizeWorkspace();
    }

    public function ask(): void
    {
        $this->authorizeWorkspace();
        $this->isOpen = true;

        $this->question = Str::squish($this->question);
        $validated = $this->validate([
            'question' => ['required', 'string', 'max:200'],
        ]);
        $intent = app(WorkflowIntentClassifier::class)->classify($validated['question']);
        $destination = $this->destinationFor($intent);
        $this->scheduledAppointments = [];

        if (auth()->user()->isClinicStaff()
            && $intent === 'appointments_queue'
            && ($scheduleWindow = $this->scheduleWindow($validated['question'])) !== null) {
            $appointments = Appointment::query()
                ->with('patient:id,first_name,middle_name,last_name')
                ->where('scheduled_at', '>=', $scheduleWindow['start'])
                ->where('scheduled_at', '<', $scheduleWindow['end'])
                ->whereIn('status', ['pending', 'scheduled'])
                ->orderBy('scheduled_at')
                ->get();

            $this->scheduledAppointments = $appointments
                ->map(fn (Appointment $appointment): array => [
                    'name' => $appointment->patient->full_name,
                    'time' => $appointment->scheduled_at->format('g:i A'),
                    'appointment_type' => $appointment->appointment_type,
                ])
                ->all();

            $this->answer = $this->scheduledAppointments === []
                ? "There are no scheduled appointments {$scheduleWindow['date_label']} from {$scheduleWindow['start']->format('g:i A')} to {$scheduleWindow['end']->format('g:i A')}."
                : "Appointments scheduled {$scheduleWindow['date_label']} from {$scheduleWindow['start']->format('g:i A')} to {$scheduleWindow['end']->format('g:i A')}:";
            $this->destinationRoute = 'appointments';

            return;
        }

        if ($destination === null) {
            $this->answer = match (true) {
                auth()->user()->isAdmin() && in_array($intent, ['check_ins', 'appointments_queue', 'patient_records', 'prescriptions'], true) => 'This clinic workflow is managed by clinic staff. Please contact clinic staff for patient records, appointments, check-ins, or prescriptions.',
                auth()->user()->isClinicStaff() && $intent === 'admin_accounts' => 'Account approvals and staff-account changes are managed by administrators. Please contact an administrator.',
                auth()->user()->isAdmin() => 'Try asking about account approvals, staff accounts, or the clinic overview.',
                default => 'Try asking about patient check-in, patient records, appointments and queue, or prescription records.',
            };
            $this->destinationRoute = null;

            return;
        }

        $this->answer = $destination['answer'];
        $this->destinationRoute = $destination['route'];
    }

    public function toggle(): void
    {
        $this->authorizeWorkspace();
        $this->isOpen = ! $this->isOpen;
    }

    public function close(): void
    {
        $this->authorizeWorkspace();
        $this->isOpen = false;
    }

    public function askSuggestedQuestion(string $question): void
    {
        $this->question = $question;
        $this->ask();
    }

    /**
     * @return array{answer: string, route: string, label: string}|null
     */
    private function destinationFor(?string $intent): ?array
    {
        $user = auth()->user();

        if ($user->isAdmin()) {
            return match ($intent) {
                'admin_accounts' => [
                    'answer' => 'Review applications and manage authorized staff accounts in User accounts.',
                    'route' => 'admin.accounts',
                    'label' => 'User accounts',
                ],
                'clinic_overview' => [
                    'answer' => 'The Clinic overview shows aggregate activity and account shortcuts.',
                    'route' => 'dashboard',
                    'label' => 'Clinic overview',
                ],
                default => null,
            };
        }

        return match ($intent) {
            'check_ins' => [
                'answer' => 'Review submitted patient details before registering a patient in the queue.',
                'route' => 'check-ins.index',
                'label' => 'Patient check-in',
            ],
            'appointments_queue' => [
                'answer' => 'Open the appointment and queue workspace to schedule visits and monitor the line.',
                'route' => 'appointments',
                'label' => 'Appointments and queue',
            ],
            'prescriptions' => [
                'answer' => 'Create and review patient-linked prescription records in this workspace.',
                'route' => 'prescriptions',
                'label' => 'Prescription records',
            ],
            'patient_records' => [
                'answer' => 'Search patient records, register a patient, or open a full patient profile here.',
                'route' => 'patients',
                'label' => 'Patient records',
            ],
            'clinic_overview' => [
                'answer' => 'The clinic overview shows check-ins, queue activity, and workflow shortcuts.',
                'route' => 'dashboard',
                'label' => 'Clinic overview',
            ],
            default => null,
        };
    }

    /**
     * @return array{start: Carbon, end: Carbon, date_label: string}|null
     */
    private function scheduleWindow(string $question): ?array
    {
        if (! preg_match(
            '/\b(\d{1,2})(?::([0-5]\d))?\s*(am|pm)\s*(?:-|to|until|and)\s*(\d{1,2})(?::([0-5]\d))?\s*(am|pm)\b/i',
            $question,
            $matches,
        )) {
            return null;
        }

        if ((int) $matches[1] < 1 || (int) $matches[1] > 12 || (int) $matches[4] < 1 || (int) $matches[4] > 12) {
            return null;
        }

        $date = str_contains(strtolower($question), 'tomorrow') ? today()->addDay() : today();
        $start = Carbon::createFromFormat('Y-m-d g:i A', $date->format('Y-m-d').' '.$matches[1].':'.($matches[2] === '' ? '00' : $matches[2]).' '.strtoupper($matches[3]));
        $end = Carbon::createFromFormat('Y-m-d g:i A', $date->format('Y-m-d').' '.$matches[4].':'.($matches[5] === '' ? '00' : $matches[5]).' '.strtoupper($matches[6]));

        if ($start === false || $end === false || $end->lessThanOrEqualTo($start)) {
            return null;
        }

        return [
            'start' => $start,
            'end' => $end,
            'date_label' => $date->isToday() ? 'today' : 'tomorrow',
        ];
    }

    private function authorizeWorkspace(): void
    {
        $user = auth()->user();

        abort_unless(
            $user instanceof User
                && $user->hasWorkspaceAccess()
                && ($user->isClinicStaff() || $user->isAdmin()),
            403,
        );
    }

    public function render(): View
    {
        $this->authorizeWorkspace();

        $destinations = auth()->user()->isAdmin()
            ? [
                'admin.accounts' => ['url' => route('admin.accounts'), 'label' => 'User accounts'],
                'dashboard' => ['url' => route('dashboard'), 'label' => 'Clinic overview'],
            ]
            : [
                'check-ins.index' => ['url' => route('check-ins.index'), 'label' => 'Patient check-in'],
                'appointments' => ['url' => route('appointments'), 'label' => 'Appointments and queue'],
                'prescriptions' => ['url' => route('prescriptions'), 'label' => 'Prescription records'],
                'patients' => ['url' => route('patients'), 'label' => 'Patient records'],
                'dashboard' => ['url' => route('dashboard'), 'label' => 'Clinic overview'],
            ];

        return view('livewire.workflow-assistant', [
            'destination' => $destinations[$this->destinationRoute] ?? null,
        ]);
    }
}
