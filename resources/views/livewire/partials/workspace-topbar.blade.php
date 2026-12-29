<style>
@media (max-width: 768px) {
    .workspace-topbar {
        height: auto !important;
        min-height: 3.25rem;
        padding: 0.55rem 0.75rem !important;
        flex-wrap: wrap !important;
        gap: 0.45rem !important;
    }
    .workspace-topbar-left {
        flex: 1 1 100% !important;
        min-width: 0 !important;
        display: flex !important;
        align-items: center !important;
        gap: 0.5rem !important;
    }
    .workspace-breadcrumb {
        min-width: 0 !important;
        overflow: hidden !important;
        text-overflow: ellipsis !important;
        white-space: nowrap !important;
        font-size: 0.82rem !important;
    }
    .workspace-topbar-right {
        flex: 1 1 100% !important;
        min-width: 0 !important;
        justify-content: flex-start !important;
    }
    .workspace-clock-pill {
        max-width: 100% !important;
        font-size: 0.72rem !important;
        padding: 0.25rem 0.6rem !important;
        white-space: normal !important;
        line-height: 1.25 !important;
    }
}
</style>
<header class="workspace-topbar" role="banner">
    <div class="workspace-topbar-left">
        <button
            type="button"
            class="mobile-nav-toggle"
            aria-label="Toggle navigation"
            aria-controls="clinical-navigation"
            :aria-expanded="mobileNavigationOpen ? 'true' : 'false'"
            @click="mobileNavigationOpen = ! mobileNavigationOpen"
        >
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16" />
            </svg>
        </button>

        @php
            $segments = array_map('trim', explode('/', $section));
        @endphp

        <nav class="workspace-breadcrumb" aria-label="Breadcrumb">
            @foreach ($segments as $index => $segment)
                @if ($index > 0)
                    <svg class="workspace-breadcrumb-sep" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 3.5L10.5 8 6 12.5" />
                    </svg>
                @endif
                <span class="{{ $loop->last ? 'workspace-breadcrumb-current' : 'workspace-breadcrumb-parent' }}">
                    {{ $segment }}
                </span>
            @endforeach
        </nav>
    </div>

    <div class="workspace-topbar-right">
        <div class="workspace-clock-pill" title="Philippine Standard Time (Asia/Manila)">
            <span class="workspace-clock-dot" aria-hidden="true"></span>
            <time
                datetime="{{ \App\Support\ClinicTime::today()->toDateString() }}"
                x-data="{ nowStr: '{{ \Carbon\Carbon::now('Asia/Manila')->format('l, j F Y · h:i:s A') }}' }"
                x-init="setInterval(() => { const d = new Date(); nowStr = new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Manila', weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }).format(d) + ' · ' + new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Manila', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true }).format(d); }, 1000)"
                x-text="nowStr"
            >{{ \Carbon\Carbon::now('Asia/Manila')->format('l, j F Y · h:i:s A') }}</time>
        </div>
    </div>
</header>

@include('partials.floating-toast')

@php
    $routeName = (string) (request()->route()?->getName() ?? '');
    $isDashboardOrAuth = request()->routeIs('dashboard', 'super-admin.dashboard', 'login', 'register', 'password.*', 'verification.*');
    $hasDedicatedOverview = in_array($routeName, [
        'patients',
        'appointments',
        'prescriptions',
        'staff-activity',
        'medical-records',
        'patient-identities',
        'medical-supplies',
        'super-admin.accounts',
        'super-admin.system-monitoring',
        'super-admin.security-center',
        'profile.edit',
    ], true);

    $activeCampusCode = strtoupper(trim((string) (auth()->user()?->campus ?? 'QC')));
    $activeCampusLabel = $activeCampusCode === 'AC' ? 'Antipolo Campus (AC)' : 'Quezon City Campus (QC)';
    $sectionTitle = trim((string) ($section ?? 'Workspace'));

    $pageAiMeta = match (true) {
        str_contains($routeName, 'check-ins') => [
            'title' => 'Clinic Check-In & Triage Queue Summary',
            'summary' => 'Monitor live walk-in and scheduled student arrivals, verify QR-CDMC-020 School Health Examination Cards, and manage active consultation queue flow.',
        ],
        str_contains($routeName, 'provider-schedules') => [
            'title' => 'Provider Availability & Clinic Hours Summary',
            'summary' => 'Configure campus operating hours, lunch windows, and physician/dentist daily availability so patient bookings reflect real-time clinic coverage.',
        ],
        str_contains($routeName, 'patient-identities.import') => [
            'title' => 'AI-Assisted Student Roster Import Summary',
            'summary' => 'Upload CSV, TXT, or XLSX student rosters to automatically map columns, extract middle initials, normalize year levels, and prevent duplicate Student IDs.',
        ],
        str_contains($routeName, 'student-clinic-records') => [
            'title' => 'Student Clinical History & Longitudinal Chart Summary',
            'summary' => 'Review complete consultation encounters, vital signs, prescriptions, laboratory notes, and clearance records linked to this student.',
        ],
        str_contains($routeName, 'physician-consultations') => [
            'title' => 'Physician Consultation & Clinical Sign-Off Summary',
            'summary' => 'Conduct active medical consultations, document clinical findings, issue prescriptions, and complete student medical clearance sign-offs.',
        ],
        str_contains($routeName, 'laboratory') => [
            'title' => 'Laboratory Diagnostics & Screening Summary',
            'summary' => 'Track requested diagnostic tests, record CBC/urinalysis/X-ray results, and synchronize lab clearances with student health cards.',
        ],
        str_contains($routeName, 'patient.appointments') || str_contains($routeName, 'appointment') => [
            'title' => 'Student Appointment Booking & Schedule Summary',
            'summary' => 'Book or review medical and dental clinic visits based on live campus operating hours and available clinic providers.',
        ],
        str_contains($routeName, 'patient.visit-status') => [
            'title' => 'Live Clinic Queue & Visit Status Summary',
            'summary' => 'Track your current queue position, consultation status, and recent clinic visit updates in real time.',
        ],
        str_contains($routeName, 'patient.profile') => [
            'title' => 'Student Health Profile & School Health Card Summary',
            'summary' => 'Review your verified student identity, emergency contact details, medical history, and yearly physical exam completion status.',
        ],
        str_contains($routeName, 'workflow-assistant') => [
            'title' => 'HealthSyncAI Clinical Workflow Copilot Summary',
            'summary' => 'Use AI-assisted triage guidance, queue prioritization, and campus workflow insights tailored to your role.',
        ],
        str_contains($routeName, 'user-presence') || str_contains($routeName, 'admin-users') => [
            'title' => 'Campus Personnel & Clinic Presence Summary',
            'summary' => 'View active clinic staff, physicians, and dentists on duty and manage campus personnel access.',
        ],
        default => [
            'title' => $sectionTitle . ' — AI Workspace Summary',
            'summary' => 'Review and manage live records, actions, and clinical workflows scoped strictly to ' . $activeCampusLabel . '.',
        ],
    };
@endphp

@if (! $isDashboardOrAuth && ! $hasDedicatedOverview)
    @include('livewire.partials.ai-category-overview', [
        'title' => $pageAiMeta['title'],
        'summary' => $pageAiMeta['summary'],
        'details' => 'Campus isolation active: ' . $activeCampusLabel . ' data only.',
    ])
@endif
