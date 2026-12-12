# Page and Menu Inventory

**Baseline:** `94e312c4c24a1cac1da9229c5f63ed7dd167af60`
**Route evidence:** `routes/web.php` and `php artisan route:list --except-vendor --json` (34 app routes).

Status definitions and the scope of synthetic verification are in [README.md](README.md). V is specific to the stated action, not an assertion that every page control has been tested.

## Public and shared account pages

| Page / menu | Registered route(s) | Access | Major controls and expected result | Status / evidence |
|---|---|---|---|---|
| Home redirect | `GET /` | Public | Redirects to staff sign-in. | I |
| Sign in | `GET /login`, `POST /login` | Public | Email/password, show/hide password, remember me, forgot password; successful sign-in redirects by role. | I; role routing is source-backed, not exhaustively browser-tested |
| Account registration | `GET /register` | Public | Redirects to sign-in with a message to contact Super Admin; no self-service sign-up form. | R |
| Forgot/reset password | `GET/POST /forgot-password`, `GET/POST /reset-password/{token}` | Public, Fortify | Request reset link and submit a new password. Actual email delivery depends on configured email service. | I; live email delivery not tested |
| Email verification / 2FA / passkeys | Fortify and Passkeys routes (full route list) | Authenticated or challenge flow | Verify email, complete two-factor challenge, register/remove passkeys, confirm password for sensitive settings. | I; not all optional auth methods exercised |
| Profile and session controls | `GET /user/profile`, `PUT /user/profile-information`, `PUT /user/password`, logout/session endpoints | Authenticated; no workspace role required | Edit profile/password, manage supported security settings, end session. Workspace-specific links expose profile and logout. | I |
| Patient public check-in | `GET/POST /patient-check-in` | Public; no account required | Choose walk-in or appointment request; enter patient/contact/visit information; submit request for staff review. Submission alone does not add a queue entry. | V for synthetic submit/review; not all fields tested |
| Public appointment availability | `GET /patient-appointments/availability` | Public, throttled | Choose a date, provider, and open time based on active schedule, provider duty, lunch period, and remaining hourly capacity. | V for synthetic availability/booking path; full date/status matrix not re-exercised here |
| Private check-in and status | `GET/POST /check-in/{patient}`, `GET /patient-visits/{checkIn}` | Signed links; submission throttled | Patient-specific check-in requires valid signed URL; status view uses signed URL. Private detail views require identity verification where shown. | I; not every signed-link expiry/error path exercised |
| Patient appointment management | `GET /patient-appointments/{appointment}/manage` | Signed URL plus one-time-code verification | Verify identity, view a confirmed appointment, request reschedule to an available slot; old booking remains unless replacement slot succeeds. | P; OTP email delivery and end-to-end patient reschedule not verified |

## Super Admin workspace

**Menu:** System Overview; Access Management → Accounts & Roles; System Operations → System Monitoring, Security Center; profile; logout.

| Page | Route / server gate | Major controls and expected result | Status / evidence |
|---|---|---|---|
| System overview | `GET /super-admin` — `role:super_admin` | Account counts, read-only database health summary, links to accounts/monitoring/security. No patient-chart workflow. | I |
| Accounts & roles | `GET /super-admin/accounts` — `role:super_admin` plus account policy | Create pending accounts; search/filter; review/approve/reject; verified-school-ID prerequisite for student approval; change role or activate/deactivate approved accounts with confirmation and audit event. Account deletion is disabled. | I |
| Account details / profile reviews | `GET /super-admin/account-details` — `role:super_admin` plus account policy | Filter accounts, edit account details, record school-ID review, approve/reject profile changes and applications, activate/deactivate accounts. | I |
| System monitoring | `GET /super-admin/monitoring` — `role:super_admin` | Inspect application/database monitoring summary. | I |
| Security Center | `GET /super-admin/security` — `role:super_admin` | Inspect authentication/account security events and supported controls. | I |

## Administrator and Clinic Staff shared clinic pages

**Server gate:** `role:clinic_staff,admin`. The navigation partial shows the following menus to both roles (with role-dependent labels). This is the deployed authorization behavior even where Workflow Assistant text says otherwise.

**Menu:** Overview / Clinic Overview; Clinic Operations → Patient check-in, Appointments & queue, Medical supplies; Patient care → Patient records, Medical records, Prescription records; Clinic Staff also sees Student & Employee Identities and My activity; Administrator sees Student & Employee Identities and Staff activity.

| Page | Route / gate | Major controls and expected result | Status / evidence |
|---|---|---|---|
| Clinic overview / dashboard | `GET /dashboard` — authenticated; workspace role checks in closure | View aggregate/clinic counts, pending check-ins, queue, wait estimates, reschedules and notifications; links to patient/check-in/appointment work. | V for queue/check-in synthetic path; dashboard controls not exhaustively tested |
| Patient check-in / queue | `GET /check-ins` — `clinic_staff,admin` | Filter pending/scheduled/queue/rejected/cancelled; review/match/create patient; confirm appointment or register walk-in; register arrival; call next; complete visit; reject requests; supported bulk selection/deletion is limited to pending/rejected submissions. | V for synthetic review, queue progression and completion |
| Appointments & queue | `GET /appointments` — `clinic_staff,admin` | List/calendar, date/provider filters; create/edit/cancel appointment; schedule walk-ins; manage multi-date schedules; activate schedule; set audited availability override; review duty conflicts; link patient records. | V for availability, appointment confirmation and conflict review; other controls not fully verified |
| Patients | `GET /patients` — `clinic_staff,admin` | Search/filter, create/edit, view active/deleted, restore and remove (soft-delete) patient records; QR link. | I; not all CRUD/destructive paths tested |
| Patient chart | `GET /patients/{patient}` — `clinic_staff,admin` | Review demographic/clinical history and add supported vaccination, referral, consent records; link to appointments/records. | V for synthetic consultation/history chart linkage; all chart controls not tested |
| Medical records | `GET /medical-records` — `clinic_staff,admin` | Search/filter, view/create/edit patient-linked medical records. | V for physician SOAP linkage; separate record CRUD not fully tested |
| Prescription records | `GET /prescriptions` — `clinic_staff,admin` | Search/filter; create/edit prescription; supported supply-dispense action. | V for synthetic prescription editing; full prescription lifecycle not verified |
| Medical supplies | `GET /medical-supplies` — `clinic_staff,admin` | Edit/activate supplies, restock, record usage, inspect usage history, reverse supported dispense. | I; not fully exercised in release acceptance |
| Student & employee identities | `GET /patient-identities` — `clinic_staff,admin` | Search/filter, create/edit/verify identity, bulk verify/delete, resolve duplicates. Identity records do not themselves create patients, appointments, queues, or clinical records. | I |
| Identity import | `GET /patient-identities/import` — `clinic_staff,admin` | Download student/employee template, preview and save identity import, discard preview. This is not a Student Workspace or a patient/appointment importer. | I |
| Student clinic records / attendance | `GET /patients/{patient}/student-clinic-records` — `clinic_staff,admin` | Track requirements; record actual appointment/walk-in time-in and time-out; correct timestamps with reason and retained correction history. | V for synthetic appointment/walk-in attendance and correction history |
| QR generation | `GET /patient-check-in/qr`, `GET /patients/{patient}/qr` — `clinic_staff,admin` | Share public check-in QR or patient-specific signed check-in QR. | I |
| Staff activity | `GET /activity`, `GET /activity/export` — `clinic_staff,admin` | Filter activity and export available report. | I; export path not fully exercised |

## Physician / Dentist workspace

**Menu:** Patient Care → Assigned consultations; profile; logout. Only `physician` and `dentist` roles pass the workspace route middleware.

| Page | Route / gate | Major controls and expected result | Status / evidence |
|---|---|---|---|
| Assigned consultations | `GET /physician/consultations` — `role:physician,dentist`, active/approved workspace required | Review only appointments assigned to the signed-in provider; inspect assigned schedule; set On Duty, On Break, Lunch Break, or Unavailable; start consultation and save required SOAP fields; saved SOAP creates a medical record and completes its appointment. | V for synthetic assigned consultation, SOAP/chart linkage, completion and duty-status checks |
| Logged Out behavior | `POST /logout` | Explicit provider logout records Logged Out and flags affected future appointments for staff review; sign-in/session timeout are not equivalent duty-status changes. | V for provider conflict handling; review every resulting conflict operationally |

## Accessible control and form inventory

This is the source-backed control inventory for the registered workspace pages. Labels below are representative visible action labels, grouped where the same page renders a repeated action for every row. It records intended UI effects, not a claim that every control was individually clicked. Evidence status remains per workflow above.

| Page / role | Visible controls and forms | Expected result / guard |
|---|---|---|
| Sign in / public | Email, password, Show/Hide, Remember me, Forgot password, Sign in | Authenticate; show validation errors; reset is a separate email flow. No signup link; the prompt directs applicants to Super Admin. |
| Public check-in | Walk-in / appointment choice; date, provider and time selectors; patient identity/contact/concern fields; submit | Load availability; submit a pending request only. Appointment availability is rechecked server-side; walk-ins do not self-register in the queue. |
| Private patient links | Verify identity / one-time code; Reschedule Appointment; date/time; Confirm reschedule; Keep current appointment | Signed link and email code guard details; replacement must be available before changing the current appointment. Email delivery and complete self-reschedule remain unverified. |
| Super Admin dashboard | System Overview links: Manage accounts and roles, System monitoring, Security Center | Navigate only within `/super-admin/*`; no patient-chart actions. |
| Super Admin Accounts & Roles | Create pending account; Approve; Reject; Change role; Activate/Deactivate; search and role filter; Edit account details link | Create pending access; approval/rejection/role/access changes require Super Admin authorization; destructive or access-changing actions use confirmation and audit records. |
| Super Admin account details | Mark ID reviewed; edit/save/cancel account; approve/reject profile change; approve/reject application; search, role and status filters | Manual school-record comparison is required; changing student school ID clears verification and can suspend access pending review. |
| Administrator overview | Summary / Recent activity tabs; Staff activity link; nav menus | Switch dashboard panels or navigate to existing routes. No Administrator account-management page is registered. |
| Clinic Staff overview | Open patient directory; Review patient check-ins; Appointments and queue; Patient records; Prescription records; View all; Manage queue | Open shared Clinic Staff/Admin pages; wait estimates are decision support only. |
| Check-in review and queue | Call next patient; status filter; Select this page; Clear selection; Delete selected; Verify & register / Match & register / Create patient & register; Verify & confirm appointment; Reject; Register arrival in queue; Open patient record; Complete visit | Review and match/create patient; registration and queue assignment are staff actions; bulk deletion is limited to pending/rejected submissions; confirmation is required for deletion. |
| Appointments & queue | List View / Calendar View; Previous day / Today / Next day; Schedule Appointment; Add walk-in; provider and date filters; Activate Schedule; Save audited override; Mark reviewed; Add date / remove date; Save availability; Edit / Remove schedule; Save Appointment; Edit / Cancel / Confirm cancel / Keep | Manage appointments, multi-date schedules, availability, conflicts and cancellation history. Schedule removal is blocked where existing bookings/requests depend on it; cancellations retain history. |
| Patients | Search; active/deleted view; Select visible / Clear selection; Add patient; Edit; Save; Cancel; Remove / Remove selected; Restore; patient QR link | Search and maintain patient records; removals are soft-delete/restore workflows, not hard deletion of production patient history. |
| Patient chart / medical records | Chart tabs/sections; add vaccination/referral/consent; Open/Create/Edit/Save/Cancel medical record; search and patient filters | Persist supported patient-linked details and records; consultation SOAP links through the appointment. |
| Prescription records | Search/filter; New prescription; Edit; Save; Cancel; dispense supplies | Create/update prescription and invoke supported supply workflow. Prescription editing only was included in synthetic release verification. |
| Medical supplies | Edit; activate/deactivate; Restock; Record usage; View history; Reverse dispense; cancel dialogs | Change inventory with usage/restock history; reversing a dispense is a separate auditable workflow. Not fully exercised. |
| Student & employee identities | Search/type filter; New/Edit/Save/Cancel; Verify / bulk verify; Delete / bulk delete; duplicate resolution/review/confirm | Maintain identity records and resolve duplicates. Identity imports do not create patient or appointment records. |
| Identity import | Download student template; Download employee template; Preview; Save import; Discard preview | Preview before saving identity-only import; imported identities do not create student workspace access or clinic visits. |
| Student clinic records / attendance | Add/Edit/Save/Cancel requirement; Time in student; Record actual arrival; Time out student; Correct; Save corrected timestamps; correction history expanders | Record actual physical attendance separately from booking time; corrections require a reason and preserve before/after history. |
| Staff activity | User/date/event filters; Apply filters; Export | Filter or export authorized staff activity data. Export was not fully exercised. |
| Physician / Dentist consultations | On Duty / Available; On Break; Lunch Break; Unavailable; Record consultation; Close; Save consultation | Change own duty status; open only assigned eligible appointments; submit required SOAP fields; save creates linked record and completes appointment. Explicit logout sets Logged Out. |
| Shared account shell / assistant | Edit profile; Log out; mobile navigation toggle; AI assistant launch/close/new conversation/suggested query/send/open destination | Profile/logout and menu toggle are standard authenticated controls. The Workflow Assistant uses an intent classifier to navigate and answer limited workflow questions; it is not patient medical advice. |

## Unavailable or incomplete pages and workflows

| Function | Source observation | Status |
|---|---|---|
| Student Workspace / student practice portal | No application route or student navigation; `resources/views/student/practice.blade.php` is un-routed. Approved student access to `/dashboard` does not produce a student workspace. | R |
| Laboratory UI | `resources/views/livewire/laboratory.blade.php` exists but `route:list` has no Laboratory route and no menu link. | R (unavailable via registered application routes); underlying model/service behavior is not represented as a user-accessible workflow |
| Patient-facing symptom AI / medical advice | Public intake accepts patient-reported symptom fields; the source says no AI summary is generated. The staff Workflow Assistant routes users and is not a patient medical-advice feature. | N |
| Patient reschedule OTP delivery | Signed appointment management page and email-code challenge exist. Live outbound email/OTP delivery was intentionally not tested. | P |
| Administrator-managed Clinic Staff accounts | No Administrator account-management route exists; account/role management is under the Super Admin route group. | R |
| Exhaustive control and responsive audit | No claim is made that every one of the source controls, every route failure state, or desktop/tablet/mobile viewport has been tested for this documentation deliverable. | Not fully verified |

## Framework and runtime routes

The full route list includes 40 framework/vendor/runtime routes in addition to the 34 application routes. These are not workspace menu pages:

| Route family | Examples | Purpose / access |
|---|---|---|
| Authentication and recovery | `POST /login`, `POST /logout`, `/forgot-password`, `/reset-password/{token}`, `/email/verify`, `/email/verification-notification`, `/two-factor-challenge` | Fortify authentication, password reset, email verification, and two-factor challenge |
| Profile security | `/user/profile`, `/user/profile-information`, `/user/password`, `/user/confirm-password`, `/user/two-factor-*`, `/user/passkeys*`, `/passkeys/*` | Jetstream/Fortify/Passkeys authenticated account settings and sensitive-action confirmation |
| Framework client/runtime | `/sanctum/csrf-cookie`, `/api/user`, `/livewire/*` | CSRF/session API and Livewire updates/uploads/assets |
| Storage and health | `/storage/{path}`, `/up` | Local storage and application health endpoint; not role-workspace navigation |

The deployed application route group does not register `/laboratory`, `/student/practice`, or any student workspace route.
