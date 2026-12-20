# Spec 002 — Doctor portal, medical records, underweight alerts and referrals

| Field   | Value                                   |
|---------|-----------------------------------------|
| Status  | Approved 2026-12-15                     |
| Owner   | _(your name)_                           |
| Users   | Barangay health center staff and doctor |
| Version | 0.1                                     |
| Builds on | `specs/001-pediacare-mvp/spec.md`     |

> This is the **what** and **why**. The **how** will live in `plan.md` once this spec is approved.
> Everything in spec 001 still applies unless this file says otherwise.

---

## 1. Problem
The MVP covers growth, immunization and visits for nurses, midwives and BHWs. Requested next:
- The doctor who visits or serves the center has no account or view of their own and no way
  to see which children are booked to see them.
- Each child's allergies, conditions, medicines and documents (lab results, discharge papers)
  are kept on paper outside Pediacare.
- Underweight children are listed in the malnutrition report but are not called out when
  staff open a child's record.
- There is no single list of children referred to hospitals or the RHU.

## 2. Goal
Give the doctor a working area in Pediacare, keep each child's medical background in their record,
make underweight status hard to miss, and list referrals in one place.

## 3. Users and roles
Adds one role. All other roles in spec 001 §3 are unchanged, except as noted in §4.

| Role | Who | Can do |
|------|-----|--------|
| **Doctor** | Physician serving the center | View all child records; record visits, diagnoses, allergies and medications; upload attachments; manage their own appointments; view all reports. Cannot archive children, manage users, puroks or the vaccine schedule. |

## 4. Scope

### 4.1 Doctor portal
- Admin can assign the **Doctor** role to an account.
- After login, a Doctor lands on a **Doctor home** showing:
  - today's appointments with them, in time order,
  - children flagged underweight or severely underweight (see §4.4),
  - recent referrals they made.
- From the Doctor home, opening a child goes to the normal child profile.

### 4.2 Appointments
- Health Staff, BHW, Admin and Doctor can book an appointment for a child with a Doctor:
  date, time, reason, and notes.
- Statuses: **Scheduled**, **Completed**, **Cancelled**, **No-show**.
- Marking an appointment **Completed** links it to the visit recorded for it.
- A child's profile shows upcoming and past appointments.
- An appointment list can be filtered by date, doctor and status.
- No SMS or email reminders (still a non-goal, spec 001 §5).

### 4.3 Medical records
Each child's profile gets a **Medical background** section with:
- **Allergies:** allergen, type (food, drug, other), reaction, severity (mild, moderate, severe),
  date noted. Severe allergies are shown at the top of the child's profile.
- **Conditions / diagnoses:** name, date diagnosed, status (active, resolved), notes.
- **Medications:** medicine, dose, how often, start date, end date (optional), prescribed by.
- **Attachments:** upload a file (e.g. lab result, discharge summary) with a title and date.
  Allowed types and size limit: see open question 3.

Rules:
- Health Staff, Doctor and Admin can add and edit these. BHW can view them. Viewer cannot.
- Entries are archived, not deleted, and every create/update/archive is audit logged
  (spec 001 §4.7).
- Attachments are stored outside the public web folder and only served to signed-in users
  allowed to view the child.

### 4.4 Underweight alert
- Uses the existing WHO weight-for-age classification (`specs/001-pediacare-mvp/plan.md` §6.3).
  **No new cut-offs are introduced.**
- When a child's **latest** measurement is classified **Underweight** or **Severely underweight**,
  show an alert at the top of the child's profile with the status, z-score and measurement date.
  Severely underweight uses a stronger visual style.
- The alert also appears on the Doctor home and on the measurement confirmation after saving.
- The alert disappears once a newer measurement is no longer underweight.

### 4.5 Referral list
- A report of visits where **referral = yes**, showing child, record number, visit date,
  referred to, reason, and who referred.
- Filter by date range, purok and place referred to. Export to CSV and print (as other reports).
- Available to Admin, Health Staff and Doctor. BHW: see open question 5. Viewer: not available
  (individual records).

## 5. Non-goals
- Online booking by parents, and SMS/email appointment reminders.
- Electronic prescriptions or pharmacy/inventory links.
- Lab system integration; attachments are uploaded by hand.
- Changing WHO growth cut-offs.

## 6. Acceptance criteria

| ID | Criterion |
|----|-----------|
| AC-15 | A Doctor can open any child record but receives 403 when archiving a child, managing users, puroks or the vaccine schedule. |
| AC-16 | After login, a Doctor sees today's Scheduled appointments assigned to them and no other doctor's. |
| AC-17 | An appointment can move from Scheduled to Completed, Cancelled or No-show; a Completed appointment links to a visit. |
| AC-18 | Adding, editing or archiving an allergy, condition, medication or attachment writes an audit log entry in the same transaction. |
| AC-19 | A Viewer receives 403 for any medical background page or attachment download. |
| AC-20 | Attachments cannot be fetched by URL without signing in, and files outside the allowed types or size are rejected. |
| AC-21 | A child whose latest measurement is Underweight or Severely underweight shows the alert; a child whose latest measurement is normal does not, even if an older one was underweight. |
| AC-22 | The referral list includes every non-archived child's visit with referral = yes in the chosen range, and no others; CSV matches the screen. |

## 7. Decisions
Spec approved by the owner on 2026-12-15. Items marked _assumed_ were not answered and use
the most cautious choice; the owner can change them before go-live.
1. **Resolved:** "No Appointment" means children who missed an appointment, recorded with the
   **No-show** status. The appointment list can be filtered to No-show.
2. _Assumed:_ several doctors are supported. Any booking role can book with any active Doctor.
3. _Assumed:_ attachments accept PDF, JPG and PNG up to 5 MB each. Files are stored under
   `storage/attachments/`, outside `public/`; backing them up is added to the backup procedure.
4. _Assumed:_ a Doctor has the same visit permissions as Health Staff.
5. _Assumed:_ BHWs cannot see the referral list (Admin, Health Staff and Doctor only).
6. _Assumed:_ no separate review step for allergies or medications.
