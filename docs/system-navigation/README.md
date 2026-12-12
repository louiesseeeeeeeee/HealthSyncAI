# HealthSyncAI System Navigation

This reference describes the deployed source baseline `94e312c4c24a1cac1da9229c5f63ed7dd167af60`. It was prepared from that clean checkout, `routes/web.php`, `php artisan route:list`, the workspace navigation partials, and the linked Livewire/controllers. It is documentation only; it does not change application code or production data.

## Deliverables

| Diagram | Editable source | High-resolution export |
|---|---|---|
| Master system navigation | [`master-system-navigation.mmd`](master-system-navigation.mmd) | [`master-system-navigation.png`](master-system-navigation.png) |
| Super Admin workspace | [`super-admin-workspace.mmd`](super-admin-workspace.mmd) | [`super-admin-workspace.png`](super-admin-workspace.png) |
| Administrator workspace | [`administrator-workspace.mmd`](administrator-workspace.mmd) | [`administrator-workspace.png`](administrator-workspace.png) |
| Physician / Dentist workspace | [`physician-workspace.mmd`](physician-workspace.mmd) | [`physician-workspace.png`](physician-workspace.png) |
| Clinic Staff workspace | [`clinic-staff-workspace.mmd`](clinic-staff-workspace.mmd) | [`clinic-staff-workspace.png`](clinic-staff-workspace.png) |
| Patient-to-clinic journey (overview) | [`patient-to-clinic-workflow.mmd`](patient-to-clinic-workflow.mmd) | [`patient-to-clinic-workflow.png`](patient-to-clinic-workflow.png) |
| Patient intake and booking decisions | [`patient-intake-and-booking.mmd`](patient-intake-and-booking.mmd) | [`patient-intake-and-booking.png`](patient-intake-and-booking.png) |
| Appointment review and arrival | [`appointment-review-and-arrival.mmd`](appointment-review-and-arrival.mmd) | [`appointment-review-and-arrival.png`](appointment-review-and-arrival.png) |
| Clinic arrival through completion | [`clinic-arrival-to-completion.mmd`](clinic-arrival-to-completion.mmd) | [`clinic-arrival-to-completion.png`](clinic-arrival-to-completion.png) |
| Clinic attendance and records | [`clinic-attendance-and-records.mmd`](clinic-attendance-and-records.mmd) | [`clinic-attendance-and-records.png`](clinic-attendance-and-records.png) |
| Authentication and access control | [`authentication-access-control.mmd`](authentication-access-control.mmd) | [`authentication-access-control.png`](authentication-access-control.png) |

The Mermaid files are the editable sources. PNGs are rendered at 2x scale on a dark background. Re-render after editing with Mermaid CLI:

```sh
npx --yes @mermaid-js/mermaid-cli -i docs/system-navigation/<name>.mmd -o docs/system-navigation/<name>.png -t dark -b '#0b1220' -s 2
```

## Status labels and evidence

- **IMPLEMENTED AND VERIFIED (V):** the behavior was exercised with synthetic data during the release acceptance work. This does not mean every control on its page was tested.
- **IMPLEMENTED BUT NOT FULLY VERIFIED (I):** a route, UI, and/or server action exists in the deployed source, but the complete workflow or all role boundaries were not exercised.
- **PARTIALLY IMPLEMENTED (P):** a working part exists, but an important dependency or path is incomplete or was not verified. Patient rescheduling is available behind signed links and email one-time-code verification; live email delivery was not tested.
- **NOT IMPLEMENTED (N):** no usable feature exists in the deployed application.
- **RESTRICTED / UNAVAILABLE (R):** the function is intentionally inaccessible to the role, or no registered application route exposes it.

Evidence marked V refers to synthetic release checks: public check-in and staff review, appointment confirmation/availability, queue call and completion, assigned consultation and SOAP-to-chart linkage, patient history, provider-duty conflict review, prescription editing, and student appointment/walk-in attendance time-in/time-out and correction history. Those checks did not cover all routes, controls, screen sizes, or email delivery.

## Source inventory and authorization facts

- The deployed commit was verified as `94e312c4c24a1cac1da9229c5f63ed7dd167af60`.
- `php artisan route:list --except-vendor --json` reports **34 application routes**. The full route list has **74 entries**, including Laravel, Jetstream, Fortify, Sanctum, Livewire, storage, and health-check routes.
- The source contains **87 Blade templates**. Template presence is not proof of a registered page: `resources/views/livewire/laboratory.blade.php` and `resources/views/student/practice.blade.php` have no registered application route.
- There is **no Student Workspace**. A student identity, student account, and a patient record are distinct concepts. The student-clinic-records page is a Clinic Staff/Administrator patient-care page, not a student portal.
- Super Admin and Administrator are separate roles and route groups. `/super-admin/*` is guarded by `role:super_admin`; the Super Admin account tools are not Administrator routes.
- Actual route middleware permits both `clinic_staff` and `admin` for the shared clinic route group. The Administrator navigation renders patient-care and clinic-operation links as well. This conflicts with some Workflow Assistant copy that says those clinical routes are restricted to Clinic Staff; the diagrams follow the actual route authorization, not that copy.
- Clinic Staff and Administrator share the same server-side role gate for patients, appointments, check-ins, records, prescriptions, supplies, identities, student clinic records, and staff activity. The Super Admin manages accounts/roles; an Administrator account-management route for Clinic Staff is not present.
- No Laboratory page is reachable through the deployed route table. A Blade template exists, but it is not exposed as a registered route.
- The public check-in form stores patient-reported concerns; it explicitly says no AI summary is generated. The visible Workflow Assistant is an authenticated staff navigation helper, not a patient symptom/medical-advice assistant.

See the [page and menu inventory](page-menu-inventory.md), [role-permission matrix](role-permission-matrix.md), and diagrams for page-level paths and caveats.
