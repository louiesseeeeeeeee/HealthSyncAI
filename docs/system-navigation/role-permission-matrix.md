# Role-Permission Matrix

This matrix reflects deployed route middleware and visible navigation at `94e312c4c24a1cac1da9229c5f63ed7dd167af60`, not intended future policy. The role names are separate. “Allowed” means the route gate permits the role; it is not a claim that every control has been exhaustively tested.

| Page / capability | Super Admin | Administrator | Physician / Dentist | Clinic Staff | Public patient |
|---|---|---|---|---|---|
| Staff sign-in / password recovery | Allowed | Allowed | Allowed | Allowed | No workspace role |
| Public patient check-in / appointment availability | Allowed | Allowed | Allowed | Allowed | Allowed |
| Signed private patient check-in / appointment management | Signed patient link + verification | Same | Same | Same | Signed patient link + verification |
| Super Admin dashboard | Allowed | Denied (403) | Denied (403) | Denied (403) | Denied |
| Super Admin accounts, roles, approvals | Allowed | Denied (403) | Denied (403) | Denied (403) | Denied |
| Super Admin account details / profile review | Allowed | Denied (403) | Denied (403) | Denied (403) | Denied |
| System monitoring / Security Center | Allowed | Denied (403) | Denied (403) | Denied (403) | Denied |
| Clinic dashboard | No clinic workspace route | Allowed | Redirects to assigned consultations | Allowed | Denied |
| Patient records and charts | Denied by app route group | Allowed by deployed route middleware | Denied by app route group | Allowed | Own submitted information only through public/signed flows |
| Check-in review and queue | Denied by app route group | Allowed by deployed route middleware | Denied by app route group | Allowed | Submit request; cannot approve or queue self |
| Appointments, schedule management, overrides | Denied by app route group | Allowed by deployed route middleware | Assigned schedule view; own duty-state and assigned visit actions only | Allowed | Public availability and appointment request; signed self-service reschedule |
| SOAP consultation | Denied by app route group | Denied by app route group | Allowed for assigned, non-cancelled appointments | Denied by app route group | Denied |
| Medical records | Denied by app route group | Allowed by deployed route middleware | Consultation creates linked SOAP record; no records page route | Allowed | No staff records access |
| Prescriptions / supplies | Denied by app route group | Allowed by deployed route middleware | No prescriptions route in physician workspace | Allowed | Denied |
| Student/employee identities and import | Denied by app route group | Allowed by deployed route middleware | Denied | Allowed | No staff identity-management access |
| Student clinic attendance and corrections | Denied by app route group | Allowed by deployed route middleware | Denied | Allowed | No staff attendance access |
| Activity and export | Denied by app route group | Allowed by deployed route middleware | Denied | Allowed | Denied |
| Own profile, password and supported security settings | Authenticated | Authenticated | Authenticated | Authenticated | Not applicable |
| Student Workspace | No | No | No | No | No |
| Laboratory page | No registered route | No registered route | No registered route | No registered route | No registered route |

## Authorization boundaries

- `/super-admin/*` has `role:super_admin`; account actions additionally authorize through account policies. The role is distinct from `admin`.
- The shared clinic routes have `role:clinic_staff,admin`. This includes the patient, appointment, check-in, medical-record, prescription, supply, identity, attendance, and activity routes listed in the page inventory. Admin is not blocked from those URLs by the route middleware.
- `/physician/consultations` has `role:physician,dentist`, and the Livewire component additionally checks that the account is approved/active and that the appointment is assigned to the current provider.
- `hasWorkspaceAccess()` requires an active account with approved status. A pending, rejected, or inactive user has no clinic workspace access; the dashboard shows status where its route permits, while role middleware prevents access to protected workspaces.
- A student role has no registered workspace route. Student identity records and student clinic attendance are managed within the shared clinic workspace; they do not establish student access to clinic data.
- Public patient endpoints are intentionally outside staff authentication. Private patient-specific actions use signed URLs and identity verification; staff-only review and chart routes remain role-gated.

**Source/UI mismatch to retain in mind:** Workflow Assistant text describes patient workflows as restricted from Administrators, while the actual navigation and `role:clinic_staff,admin` route middleware permit Administrator access. The diagrams and this matrix follow actual server-side route gates and call out the mismatch rather than treating hidden or inconsistent help text as authorization.
