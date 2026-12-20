# Tasks 002 — Doctor portal, medical records, underweight alerts and referrals

> Work top to bottom. Each task is done only when its tests pass (`composer test`).
> AC references point to `spec.md` §6; architecture references point to `plan.md`.

## Phase 1 — Role
- [x] **T50** Migration `014` adds DOCTOR. Update `Permissions`, user role labels and route security
      tests. Doctor can read children and record visits but gets 403 on archive, users, puroks and
      schedule. _(AC-15)_

## Phase 2 — Medical records
- [x] **T51** Migrations `015`–`017`. `MedicalRecordRepository`, `MedicalRecordValidator`,
      `MedicalRecordService` (create, update, archive with audit), Medical tab, edit page, severe
      allergy banner on the profile. _(AC-18, AC-19)_
- [x] **T52** Migration `018`. `Request::$files`, `AttachmentStorage`, `AttachmentValidator`,
      `AttachmentService`, upload / download / archive routes. _(AC-18, AC-19, AC-20)_

## Phase 3 — Underweight alert
- [x] **T53** `UnderweightAlert`, `MeasurementRepository::latestForChild()`, alert on the child
      profile and after saving a measurement. _(AC-21)_

## Phase 4 — Appointments and Doctor home
- [x] **T54** Migration `019`. `AppointmentStatus`, `AppointmentRepository`, `AppointmentValidator`,
      `AppointmentService`; book, list, cancel / no-show; Appointments tab on the profile;
      completing through a visit. _(AC-17)_
- [x] **T55** `DoctorHomeService`, `DoctorController`, login redirect for DOCTOR, Doctor home with
      today's appointments, underweight children and recent referrals. _(AC-16, AC-21)_

## Phase 5 — Referral list
- [x] **T56** `ReferralRepository`, `ReferralFilterValidator`, referral report with CSV and print. _(AC-22)_

## Phase 6 — Docs
- [x] **T57** README sections, `docs/backup.md` attachment note, QA checklist steps for spec 002.
