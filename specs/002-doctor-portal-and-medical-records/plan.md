# Plan 002 — Doctor portal, medical records, underweight alerts and referrals

> This is the **how** for `spec.md` in this folder. Everything in `specs/001-pediacare-mvp/plan.md`
> still applies: same stack, layers (§2.3), patterns (§3), security rules (§7) and testing strategy (§9).
> If this plan conflicts with the spec, the spec wins.

---

## 1. Roles and permissions

Migration `014` adds `DOCTOR` to `users.role`. `Permissions::MATRIX` gains `DOCTOR` and new keys:

| Permission | Roles |
|------------|-------|
| `session.logout`, `children.read`, `visits.create`, `visits.update`, `reports.aggregate` | existing roles **+ DOCTOR** |
| `medical.read` | ADMIN, STAFF, BHW, DOCTOR |
| `medical.manage` | ADMIN, STAFF, DOCTOR |
| `appointments.read`, `appointments.book` | ADMIN, STAFF, BHW, DOCTOR |
| `appointments.status` | ADMIN, STAFF, DOCTOR (a Doctor only for their own appointments — checked in the service) |
| `referrals.read` | ADMIN, STAFF, DOCTOR |
| `doctor.home` | DOCTOR |

DOCTOR is **not** added to `children.create`, `children.update`, `children.archive`, `children.restore`,
`measurements.*`, `immunizations.*`, `users.manage`, `puroks.manage`, `schedule.manage` or `audit.read`
(spec §3: "Cannot archive children, manage users, puroks or the vaccine schedule").
`UserValidator` already derives valid roles from `session.logout`, so Admin can assign DOCTOR once it
is in the matrix. `UserController` gains the label "Doctor".

## 2. Database (new migrations, one statement each)

```
014_add_doctor_role.sql        ALTER users.role ENUM(... ,'DOCTOR')
015_create_allergies.sql       id, child_id FK, allergen VARCHAR(255), allergy_type ENUM('FOOD','DRUG','OTHER'),
                               reaction TEXT NULL, severity ENUM('MILD','MODERATE','SEVERE'), noted_on DATE NULL,
                               recorded_by FK users, archived_at DATETIME NULL, created_at, updated_at
016_create_conditions.sql      id, child_id FK, name VARCHAR(255), diagnosed_on DATE NULL,
                               status ENUM('ACTIVE','RESOLVED'), notes TEXT NULL, recorded_by FK, archived_at, created_at, updated_at
017_create_medications.sql     id, child_id FK, medicine VARCHAR(255), dose VARCHAR(100), frequency VARCHAR(100),
                               start_date DATE, end_date DATE NULL, prescribed_by VARCHAR(255) NULL,
                               recorded_by FK, archived_at, created_at, updated_at
018_create_attachments.sql     id, child_id FK, title VARCHAR(255), document_date DATE NULL,
                               original_name VARCHAR(255), stored_name CHAR(64) UNIQUE, mime_type VARCHAR(50),
                               size_bytes INT UNSIGNED, uploaded_by FK, archived_at, created_at
019_create_appointments.sql    id, child_id FK, doctor_id FK users, scheduled_at DATETIME, reason VARCHAR(255),
                               notes TEXT NULL, status ENUM('SCHEDULED','COMPLETED','CANCELLED','NO_SHOW'),
                               visit_id FK visits NULL UNIQUE, booked_by FK, created_at, updated_at,
                               INDEX (doctor_id, scheduled_at), INDEX (child_id, scheduled_at)
```

All foreign keys `ON DELETE RESTRICT`; records are archived, never deleted (AGENTS.md).

## 3. Components

| Layer | New classes |
|-------|-------------|
| Domain | `Enums/AppointmentStatus` (allowed transitions), `Growth/UnderweightAlert` (pure: latest measurement → alert or null) |
| Validation | `MedicalRecordValidator` (allergy / condition / medication), `AttachmentValidator`, `AppointmentValidator`, `ReferralFilterValidator` |
| Repositories | `MedicalRecordRepository` (3 tables, whitelisted table map), `AttachmentRepository`, `AppointmentRepository`, `ReferralRepository`, plus `MeasurementRepository::latestForChild()` |
| Services | `MedicalRecordService`, `AttachmentService` (+ `Support/AttachmentStorage` for file I/O), `AppointmentService`, `DoctorHomeService`, `ReferralReportService` |
| Controllers | `MedicalRecordController`, `AttachmentController`, `AppointmentController`, `DoctorController`, `ReferralController` (separate from `ReportController` so its constructor is unchanged) |
| Views | `children/medical.php` tab, `medical/edit.php`, `appointments/create.php`, `appointments/index.php`, `children/appointments.php` tab, `doctor/home.php`, `reports/referrals.php`, `partials/underweight-alert.php` |

`Request` gains a read-only `files` array (from `$_FILES`), defaulting to `[]`.

## 4. Key logic

### 4.1 Medical records
- One service handles three record types through a fixed map
  (`allergies`, `conditions`, `medications` → table and validator rules). The type comes from the
  URL and is checked against the map; table names are never built from input.
- Create, update and archive each run in one transaction with `AuditLogger::log()` (AC-18).
- Profile gains a **Medical** tab. Active SEVERE allergies are listed at the top of every profile tab.

### 4.2 Attachments
- Allowed: `application/pdf`, `image/jpeg`, `image/png`, detected with `finfo` from the file
  contents (not the browser's type or the file name), max 5 MB (5,242,880 bytes) (spec §7 decision 3).
- Upload must pass `is_uploaded_file()`. Stored as `storage/attachments/<64 hex random>` with no
  extension; directory is outside `public/` and created `0700`.
- Order: validate → move file → DB transaction (insert + audit) → commit. If the DB step fails the
  moved file is deleted.
- Download `GET /children/{id}/attachments/{attachmentId}` requires `medical.read`, checks the
  attachment belongs to the child and is not archived, and responds with the stored MIME type,
  `Content-Disposition: attachment`, `Cache-Control: no-store` (AC-19, AC-20).
- `docs/backup.md` notes that `storage/attachments/` must be copied with database backups.

### 4.3 Appointments
- `AppointmentStatus` transitions: SCHEDULED → COMPLETED | CANCELLED | NO_SHOW. Others are final (AC-17).
- **Completed** is set only by recording a visit from the appointment: the visit form carries
  `appointment_id`; `VisitService::record()` inserts the visit, sets `status = COMPLETED` and
  `visit_id`, and audits both in the same transaction. The appointment must be SCHEDULED, belong to
  the same child, and (for a Doctor actor) belong to that Doctor.
- Cancel / No-show via `POST /appointments/{id}/status`.
- `doctor_id` must be an active user with role DOCTOR. Appointments cannot be booked for archived
  children or in the past.
- List `GET /appointments`: filters date (default today), doctor, status; 25 per page.

### 4.4 Doctor home (`GET /doctor`)
- Login redirects a DOCTOR to `/doctor`; other roles keep `/login` as before.
- Today's SCHEDULED appointments where `doctor_id` = current user, ordered by time (AC-16).
- Underweight children: non-archived children whose latest measurement has
  `wfa_status` in (Underweight, Severely underweight), severe first, limit 25.
- Recent referrals: the Doctor's own visits with `referred = 1`, newest 10.

### 4.5 Underweight alert
- `UnderweightAlert::fromMeasurement(?array $latest)` returns null unless `wfa_status` is
  `Underweight` or `Severely underweight` (existing WHO classification, plan 001 §6.3 — no new cut-offs).
- Shown on the child profile (all tabs), on the Doctor home, and in the flash message after a
  measurement is saved (AC-21).

### 4.6 Referral list (`GET /reports/referrals`)
- Visits with `referred = 1` and `visit_date` in [from, to] (default: first of month → today),
  optional purok and "referred to" contains-text filter, archived children excluded unless
  `include_archived=1` (AC-12, AC-22). 25 per page, CSV and print through `ReportOutput`.

## 5. Testing
- Unit tests with mocked repositories for permissions, validators, services, transitions and routes.
- Integration tests against `pediacare_test` for the new repositories and the referral query.
- Every test name references AC-15 … AC-22.
- `RouteSecurityReviewTest` role lists are extended with DOCTOR.
