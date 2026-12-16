<?php

namespace App\Livewire;

use App\Services\GeminiService;
use App\Models\Appointment;
use App\Models\User;
use App\Services\WorkflowIntentClassifier;
use App\Support\ClinicTime;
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
     * @var list<array{
     *     question: string,
     *     answer: string,
     *     destination_route: ?string,
     *     navigation_routes: list<string>,
     *     scheduled_appointments: list<array{name: string, time: string, appointment_type: string}>
     * }>
     */
    public array $conversation = [];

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
        $question = $validated['question'];
        $intent = app(WorkflowIntentClassifier::class)->classify($question);
        $destination = $this->destinationFor($intent);
        $this->scheduledAppointments = [];

        // 1. Keep your exact database lookup for Smart Appointment schedules
        if (auth()->user()->isClinicStaff()
            && $intent === 'appointments_queue'
            && ($scheduleWindow = $this->scheduleWindow($question)) !== null) {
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
                    'time' => ClinicTime::formatAppointment($appointment->scheduled_at, 'g:i A'),
                    'appointment_type' => $appointment->appointment_type,
                ])
                ->all();

            $this->answer = $this->scheduledAppointments === []
                ? "There are no scheduled appointments {$scheduleWindow['date_label']} from {$scheduleWindow['start']->format('g:i A')} to {$scheduleWindow['end']->format('g:i A')}."
                : "Appointments scheduled {$scheduleWindow['date_label']} from {$scheduleWindow['start']->format('g:i A')} to {$scheduleWindow['end']->format('g:i A')}:";
            $this->destinationRoute = 'appointments';
            $this->appendConversation($question, $intent);
            $this->question = '';

            return;
        }

        // 2. Keep strict role-boundary blocks, but use Gemini for open-ended questions
        if ($destination === null) {
            if (auth()->user()->isAdmin() && in_array($intent, ['check_ins', 'appointments_queue', 'patient_records', 'prescriptions'], true)) {
                $this->answer = 'This clinic workflow is managed by clinic staff. Please contact clinic staff for patient records, appointments, check-ins, or prescriptions.';
                $this->destinationRoute = null;
                $this->appendConversation($question, $intent);
                $this->question = '';

                return;
            }

            if ($intent === 'admin_accounts') {
                $this->answer = 'System accounts can only be created and managed by a Super Admin. Please contact your Super Admin.';
                $this->destinationRoute = null;
                $this->appendConversation($question, $intent);
                $this->question = '';

                return;
            }

            // Call Gemini AI with full workspace role-scope boundaries and natural conversational tone
            $roleName = match (true) {
                auth()->user()->isSuperAdmin() => 'Super Admin',
                auth()->user()->isAdmin() => 'Clinic Admin',
                auth()->user()->isPhysician() => 'Physician or Dentist',
                auth()->user()->isClinicStaff() => 'Clinic Staff / Nurse',
                default => 'Student / Patient',
            };

            $recentTurns = collect($this->conversation ?? [])
                ->slice(-6)
                ->map(fn ($item) => "User: " . ($item['question'] ?? '') . "\nAssistant: " . ($item['answer'] ?? ''))
                ->implode("\n");

            $systemInstruction = "You are HealthSyncAI, a warm, natural, conversational clinic assistant at World Citi Colleges (WCC). "
                . "Talk like a helpful, knowledgeable human colleague—never like a stiff pre-scripted bot. "
                . "The current user's role is {$roleName}.\n\n"
                . "STRICT WORKSPACE SCOPE LIMITS:\n"
                . "- Super Admin: Only handles system account approvals, staff/admin/provider profile change requests, security logs, and database/system monitoring (not clinical care).\n"
                . "- Clinic Admin: Only handles Clinic Overview & analytics, Student Identities/imported rosters, Provider Schedules, and Staff Activity audit logs (cannot approve accounts/profile changes, inspect raw database/system monitoring, or manage clinical records/prescriptions).\n"
                . "- Clinic Staff / Nurse: Handles Check-Ins/Queue, Appointments, Student/Patient Clinic Records, triage, and Medical Supplies (cannot approve accounts/profile changes, inspect raw database/security logs, or issue physician prescriptions).\n"
                . "- Physician / Dentist: Handles Consultations, Prescriptions, Laboratory orders, and duty schedules (cannot manage accounts, staff profile changes, inventory, or database monitoring).\n"
                . "- Student / Patient: Only handles their own appointments, visit status, and personal profile.\n\n"
                . "If the user asks for something outside {$roleName}'s scope, politely and naturally explain who handles it and guide them to what they can access. "
                . "Keep replies natural, friendly, and concise (2 to 4 sentences).\n\n"
                . ($recentTurns !== '' ? "Recent conversation:\n{$recentTurns}" : '');

            $this->answer = app(GeminiService::class)->ask($question, $systemInstruction);
            $this->destinationRoute = null;
            $this->appendConversation($question, $intent);
            $this->question = '';

            return;
        }

        // 3. Keep exact route navigation matches
        $this->answer = $destination['answer'];
        $this->destinationRoute = $destination['route'];
        $this->appendConversation($question, $intent);
        $this->question = '';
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

    public function startNewConversation(): void
    {
        $this->authorizeWorkspace();
        $this->reset('question', 'answer', 'destinationRoute', 'scheduledAppointments', 'conversation');
        $this->resetValidation();
    }

    /**
     * @return array{answer: string, route: string, label: string}|null
     */
    private function destinationFor(?string $intent): ?array
    {
        $user = auth()->user();

        if ($user->isSuperAdmin()) {
            return match ($intent) {
                'workspace_navigation' => [
                    'answer' => 'Your Super Admin Workspace includes System Overview, Accounts & Roles, System Monitoring, and Security Center. Use the links below to open each section.',
                    'route' => 'super-admin.dashboard',
                    'label' => 'System overview',
                ],
                'clinic_overview' => [
                    'answer' => 'Open the Super Admin system overview for account and system activity.',
                    'route' => 'super-admin.dashboard',
                    'label' => 'System overview',
                ],
                'admin_accounts' => [
                    'answer' => 'Create and manage internal accounts from Accounts & Roles.',
                    'route' => 'super-admin.accounts',
                    'label' => 'Accounts & roles',
                ],
                'system_monitoring' => [
                    'answer' => 'Review system activity and service health in System Monitoring.',
                    'route' => 'super-admin.monitoring',
                    'label' => 'System monitoring',
                ],
                'security_center' => [
                    'answer' => 'Review account security controls and events in the Security Center.',
                    'route' => 'super-admin.security',
                    'label' => 'Security center',
                ],
                'profile' => [
                    'answer' => 'Open your profile from the account section of the workspace.',
                    'route' => 'profile.show',
                    'label' => 'My profile',
                ],
                default => null,
            };
        }

        if ($user->isPhysician()) {
            return match ($intent) {
                'workspace_navigation', 'assigned_consultations' => [
                    'answer' => $intent === 'workspace_navigation'
                        ? 'Your Physician/Dentist Workspace is centered on Assigned Consultations. Profile controls are at the bottom of the sidebar.'
                        : 'Open Assigned Consultations to review your patient visits.',
                    'route' => 'physician.consultations',
                    'label' => 'Assigned consultations',
                ],
                'profile' => [
                    'answer' => 'Open your profile from the account section of the workspace.',
                    'route' => 'profile.show',
                    'label' => 'My profile',
                ],
                default => null,
            };
        }

        if ($user->isAdmin()) {
            return match ($intent) {
                'workspace_navigation' => [
                    'answer' => 'Your Admin Workspace includes Clinic Overview and Student & Employee Identities. Patient clinical workflows remain restricted to authorized clinic staff.',
                    'route' => 'dashboard',
                    'label' => 'Clinic overview',
                ],
                'clinic_overview' => [
                    'answer' => 'The Clinic overview shows aggregate activity and account shortcuts.',
                    'route' => 'dashboard',
                    'label' => 'Clinic overview',
                ],
                'identity_management' => [
                    'answer' => 'Review student and employee identity records in Student & Employee Identities.',
                    'route' => 'patient-identities',
                    'label' => 'Student & employee identities',
                ],
                'profile' => [
                    'answer' => 'Open your profile from the account section of the workspace.',
                    'route' => 'profile.show',
                    'label' => 'My profile',
                ],
                default => null,
            };
        }

        return match ($intent) {
            'workspace_navigation' => [
                'answer' => 'Your Clinic Staff Workspace groups Patient Check-in, Appointments & Queue, Patient Records, Prescription Records, Identity tracking, and Staff Activity.',
                'route' => 'dashboard',
                'label' => 'Clinic overview',
            ],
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
            'identity_management' => [
                'answer' => 'Review student and employee identity records in Student & Employee Identities.',
                'route' => 'patient-identities',
                'label' => 'Student & employee identities',
            ],
            'profile' => [
                'answer' => 'Open your profile from the account section of the workspace.',
                'route' => 'profile.show',
                'label' => 'My profile',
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

        $date = str_contains(strtolower($question), 'tomorrow')
            ? ClinicTime::today()->addDay()
            : ClinicTime::today();
        $start = ClinicTime::parseAppointment(
            $date->format('Y-m-d').' '.$matches[1].':'.($matches[2] === '' ? '00' : $matches[2]).' '.strtoupper($matches[3]),
        );
        $end = ClinicTime::parseAppointment(
            $date->format('Y-m-d').' '.$matches[4].':'.($matches[5] === '' ? '00' : $matches[5]).' '.strtoupper($matches[6]),
        );

        if ($start === false || $end === false || $end->lessThanOrEqualTo($start)) {
            return null;
        }

        return [
            'start' => $start,
            'end' => $end,
            'date_label' => $date->toDateString() === ClinicTime::today()->toDateString() ? 'today' : 'tomorrow',
        ];
    }

    private function authorizeWorkspace(): void
    {
        $user = auth()->user();

        abort_unless(
            $user instanceof User
                && $user->hasWorkspaceAccess()
                && ($user->isClinicStaff() || $user->isAdmin() || $user->isSuperAdmin() || $user->isPhysician()),
            403,
        );
    }

    /**
     * @return list<string>
     */
    private function navigationRoutesFor(User $user): array
    {
        return match (true) {
            $user->isSuperAdmin() => ['super-admin.dashboard', 'super-admin.accounts', 'super-admin.monitoring', 'super-admin.security', 'profile.show'],
            $user->isPhysician() => ['physician.consultations', 'profile.show'],
            $user->isAdmin() => ['dashboard', 'patient-identities', 'profile.show'],
            default => ['dashboard', 'check-ins.index', 'appointments', 'patients', 'prescriptions', 'patient-identities', 'activity', 'profile.show'],
        };
    }

    private function appendConversation(string $question, ?string $intent): void
    {
        $this->conversation[] = [
            'question' => $question,
            'answer' => $this->answer,
            'destination_route' => $this->destinationRoute,
            'navigation_routes' => $intent === 'workspace_navigation'
                ? $this->navigationRoutesFor(auth()->user())
                : [],
            'scheduled_appointments' => $this->scheduledAppointments,
        ];
        $this->conversation = array_slice($this->conversation, -10);
    }

    public function render(): View
    {
        $this->authorizeWorkspace();

        $user = auth()->user();
        $destinations = match (true) {
            $user->isSuperAdmin() => [
                'super-admin.dashboard' => ['url' => route('super-admin.dashboard'), 'label' => 'System overview'],
                'super-admin.accounts' => ['url' => route('super-admin.accounts'), 'label' => 'Accounts & roles'],
                'super-admin.monitoring' => ['url' => route('super-admin.monitoring'), 'label' => 'System monitoring'],
                'super-admin.security' => ['url' => route('super-admin.security'), 'label' => 'Security center'],
                'profile.show' => ['url' => route('profile.show'), 'label' => 'My profile'],
            ],
            $user->isPhysician() => [
                'physician.consultations' => ['url' => route('physician.consultations'), 'label' => 'Assigned consultations'],
                'profile.show' => ['url' => route('profile.show'), 'label' => 'My profile'],
            ],
            $user->isAdmin() => [
                'dashboard' => ['url' => route('dashboard'), 'label' => 'Clinic overview'],
                'patient-identities' => ['url' => route('patient-identities'), 'label' => 'Student & employee identities'],
                'profile.show' => ['url' => route('profile.show'), 'label' => 'My profile'],
            ],
            default => [
                'check-ins.index' => ['url' => route('check-ins.index'), 'label' => 'Patient check-in'],
                'appointments' => ['url' => route('appointments'), 'label' => 'Appointments and queue'],
                'prescriptions' => ['url' => route('prescriptions'), 'label' => 'Prescription records'],
                'patients' => ['url' => route('patients'), 'label' => 'Patient records'],
                'dashboard' => ['url' => route('dashboard'), 'label' => 'Clinic overview'],
                'patient-identities' => ['url' => route('patient-identities'), 'label' => 'Student & employee identities'],
                'activity' => ['url' => route('activity'), 'label' => 'Staff activity'],
                'profile.show' => ['url' => route('profile.show'), 'label' => 'My profile'],
            ],
        };

        $suggestions = match (true) {
            $user->isSuperAdmin() => [
                ['icon' => '▦', 'title' => 'System overview', 'detail' => 'Open your Super Admin workspace', 'question' => 'How do I navigate my workspace?'],
                ['icon' => '▤', 'title' => 'Accounts & roles', 'detail' => 'Create and manage internal accounts', 'question' => 'Where do I manage accounts and roles?'],
                ['icon' => '▧', 'title' => 'System monitoring', 'detail' => 'Review system activity', 'question' => 'Where is system monitoring?'],
                ['icon' => '◆', 'title' => 'Security center', 'detail' => 'Review account security', 'question' => 'Where is the security center?'],
            ],
            $user->isPhysician() => [
                ['icon' => '▣', 'title' => 'Assigned consultations', 'detail' => 'Open your clinical work queue', 'question' => 'Where are my assigned consultations?'],
                ['icon' => '♙', 'title' => 'Workspace navigation', 'detail' => 'See your available sections', 'question' => 'How do I navigate my workspace?'],
            ],
            $user->isAdmin() => [
                ['icon' => '♙', 'title' => 'User accounts', 'detail' => 'Review staff access', 'question' => 'How do I approve an account?'],
                ['icon' => '▦', 'title' => 'Clinic overview', 'detail' => 'View clinic activity', 'question' => 'Where is the clinic overview?'],
                ['icon' => '♙', 'title' => 'Student & employee identities', 'detail' => 'Review identity records', 'question' => 'Where can I manage student and employee identities?'],
            ],
            default => [
                ['icon' => '↪', 'title' => 'Patient check-in', 'detail' => 'Review and register check-ins', 'question' => 'Where do I review patient check-ins?'],
                ['icon' => '♙', 'title' => 'Patient records', 'detail' => 'Find and update records', 'question' => 'Where can I search patient records?'],
                ['icon' => '▣', 'title' => 'Appointments & queue', 'detail' => 'Schedule and monitor visits', 'question' => 'Where do I find appointments and queue?'],
                ['icon' => 'Rx', 'title' => 'Prescription records', 'detail' => 'Open patient prescriptions', 'question' => 'Where can I find prescriptions?'],
                ['icon' => '◷', 'title' => 'Today’s appointments', 'detail' => 'Check a time window', 'question' => 'Who is scheduled between 12 PM and 1 PM today?'],
                ['icon' => '♙', 'title' => 'Workspace navigation', 'detail' => 'See your available sections', 'question' => 'How do I navigate my workspace?'],
            ],
        };

        return view('livewire.workflow-assistant', [
            'destinations' => $destinations,
            'suggestions' => $suggestions,
        ]);
    }
}
