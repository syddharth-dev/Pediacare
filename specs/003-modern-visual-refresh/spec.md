# Spec 003 — Modern visual refresh (brand palette and logo)

| Field   | Value                                  |
|---------|----------------------------------------|
| Status  | Approved 2026-12-16 (palette and logo supplied by owner; replaces the first "Calm clinic" teal draft) |
| Users   | All signed-in roles and the login page |
| Version | 0.1                                    |

## 1. Problem
The interface uses a generic bright-blue software look. The owner asked for a more modern design
that feels like a health service.

## 2. Goal
Restyle every screen with the owner's medical palette and PediaCare logo without changing what any page does.

## 3. Scope
- Owner palette: text `#122056` (navy), accent `#5B65DC` (buttons, links, active menu bar),
  secondary buttons and list items `#EEEFFD`, page background `#FAFAFD`, menu bar and cards `#FFFFFF`.
- PediaCare logo (mother and child in a heart) in the sidebar and on the login page; the logo mark is the browser tab icon.
- White sidebar; the current page has a lavender background and an accent bar.
- Modern buttons: solid accent with a soft coloured shadow, slight lift on hover, press on click,
  clear focus ring. Secondary actions use the light lavender.
- Rounder cards and inputs, lighter borders, larger page titles.
- Status colours (green active, amber due, red overdue / severe) keep their meaning.

### 3.1 Workspace page (added 2026-12-16 at the owner's request)
- A greeting with the user's name and today's date.
- "Today at the center" figures from the live records, each shown only when the role may open the page behind it:
  children on file and new this month (children.read; Viewer sees the number only, without a link),
  children whose latest measurement is underweight (children.read), children with overdue vaccines
  (children.read, same rule as the defaulter list), appointments scheduled today (appointments.read),
  and measurements recorded this month (reports.aggregate).
- "Needs attention": the three most underweight children and the next scheduled appointments today,
  each linking to the child record. Not shown to Viewer (no individual records, AC-03).
- Shortcut cards say plainly what each page is for.
- Gentle motion: figures count up and cards fade in once on load, buttons and cards respond to hover
  and press. All motion is skipped when the device asks for reduced motion.

### 3.2 Screen fixes found in QA (2026-12-16)
- The logo and the bare site address (`/`) opened "Page not found"; they now open the workspace.
- The sidebar changed from page to page (some pages showed only "Children"); every page now shows
  the same menu for the role.
- Doctors saw "Register child" buttons on the children list that led to a permission error.
- Not found, no permission and expired form answers were bare text; they now show a styled page
  with a way back to the workspace.

### 3.3 Sidebar and account (added 2026-12-16 at the owner's request)
- The sidebar is navy (`#122056`, from the owner palette) so it stands apart from the page; the
  current page is marked with the accent colour.
- The signed-in person's initials, name, role and a Sign out button sit at the bottom of the
  sidebar on every page, instead of in the page header.
- On wide screens a button at the top of the sidebar hides it down to an icon rail and shows it
  again. The browser remembers the choice. On phones the existing Menu button is used instead.
- The workspace figures are grouped into one "At a glance" panel: a growth-status bar with counts
  and percentages, a plain sentence about who needs follow-up, and vaccines, today's appointments
  and this month's work side by side.

### 3.4 Page polish for every role (added 2026-12-20 at the owner's request)
Owner's words: "enhance the ui more without doing any changes to the features and functionalities,
only the ui for each role". Styling only, from a review of every page for each role:
- A white title bar with the page name stays at the top while the page scrolls (not on phones).
- Panels share one width; tables and form sections inside a panel sit flat instead of box-in-box.
- Tables: record numbers stay on one line, lists of overdue doses are compact and top-aligned.
- Report figures share one style (no colour by position). Filters sit on one line where they fit.
- Accounts are one roster list; the audit log is one list of changes.
- One strong button per panel: links to other lists and the medical "Add" buttons use the
  secondary style. Underweight alerts use a coloured edge; severe stays stronger (spec 002 §4.4).
- Fixes: the Viewer's "This month" figures, the month picker width, a gap under the phone menu.

### 3.5 Sign-in page (added 2026-12-20 at the owner's request)
Owner's words: "make the login ui similar to this type of landing page dont change the functionalities
just the design", with a reference image (framed split card, soft colour field, glass ball, form with icons); the ball was then replaced at the owner's request ("change the ball into something pediacare related").
- Soft brand-colour background; one rounded frame with an art panel on the left (brand-colour mesh,
  large "PediaCare" wordmark, a glass heart with a medical cross (from the logo), "Child health records" and one plain sentence) and on the
  right the form panel (logo tile, "Welcome back", fields with icons, pill Sign in button) above a note
  card with the RA 10173 privacy note.
- The reference's Remember me, Forgot password, Google sign-in, Sign up and user count are not added:
  they would be new features or invented figures.
- Fits a 1280 × 720 screen; on phones the art becomes a short header above the form.

### 3.6 Signed-in pages follow the sign-in palette (added 2026-12-20 at the owner's request)
Owner's words: "for the main page follow the color palette used in the log in ui to make it look like more nice".
- The soft lavender-blue wash behind every page; frosted white panels with a white rim, soft indigo
  shadow and larger corners; a frosted title bar.
- Pill buttons with a soft glow, white fields with a focus ring, profile tabs as a pill track.
- The workspace greeting becomes a banner in the sign-in art colours with the glass heart.
- The sidebar stays dark (spec 003 §3.3) but shades from navy into violet; menu text keeps AA contrast.

### 3.7 3D-style motion on the sign-in art (added 2026-12-20 at the owner's request)
Owner's words: "do that animation on the log in page of this project without adding any functionalities,
make it look like 3d", pointing to a landing page with a 3D glass scene. Original CSS-only version:
- A glass floor in perspective that glides slowly, two ribbon waves drifting behind, the glass heart turning gently in 3D as it floats, and the
  "PediaCare" letters rising into place one by one on load. (Two glass cubes were removed at the owner's request: "remove the cube".)
- Decorative only (`aria-hidden`); no new behaviour. Still when the device asks for reduced motion (AC-28).
- Phones: floor hidden; waves and the small heart remain.

### 3.8 Polish pass (added 2026-12-20 at the owner's request)
Owner's words: "polish everything there are some parts that is not working properly like when i hovered the sign in button it keeps flickering".
- Buttons no longer move on hover or press. The 1px lift moved a button out from under the pointer at its bottom edge,
  so hover switched on and off (flicker). Hover and press are shown with colour and shadow only.
- Pill buttons use one solid colour in both states so the hover change fades instead of jumping.
- The background wash sits on a fixed layer and content panels no longer blur what is behind them, for smoother scrolling.
- The drifting waves on the sign-in art fade out at the bottom instead of ending in a hard line.

## 4. Out of scope
- Any change to features, routes, permissions or data. The only markup change is the logo image.
- Web fonts or CDNs: the app must keep working without internet, so only system fonts are used.
- Printed reports keep their current plain black-on-white layout.
- Growth chart line colours (they encode WHO reference curves).

## 5. Non-functional
- Text contrast meets WCAG AA (4.5:1 body text, 3:1 input borders and large text).
- Keyboard focus stays clearly visible on the dark sidebar and on light pages.
- Layout still works on phone width (≤ 700 px) and respects reduced motion.

## 6. Acceptance criteria
| ID | Criterion |
|----|-----------|
| AC-23 | The stylesheet uses the owner palette (no old `#245cf5`), and the sidebar and login page show the PediaCare logo. |
| AC-24 | Primary text, muted text and button text meet WCAG AA contrast against their backgrounds. |
| AC-25 | No page loads fonts or styles from the internet. |
| AC-26 | The workspace shows live figures and attention lists only for permitted roles; Viewer sees no child names or record links. |
| AC-27 | `/` opens the workspace; every page shows the same role-filtered menu; short 4xx answers show a styled page with a link to the workspace. |
| AC-28 | Animations are disabled when reduced motion is requested. |
| AC-29 | The sidebar is navy with AA-contrast text, shows the account and a Sign out form on every page, and has a labelled hide/show button whose choice is remembered. |
| AC-30 | Page polish (§3.4) is screen-only, so printed reports keep their plain layout, and it changes no route, permission or form field. |
| AC-31 | The sign-in page uses the framed art-and-form layout of §3.5 with the unchanged sign-in form (same fields, CSRF token and action) and no sign-up, password reset or third-party sign-in. |
| AC-32 | Signed-in pages use the §3.6 palette, screen-only, and the sidebar text keeps WCAG AA contrast across the navy-to-violet blend. |
| AC-33 | The sign-in scene is decorative (hidden from screen readers) and all of its motion stops under reduced motion. |
| AC-34 | Buttons, including Sign in, do not move on hover or press, so hovering never flickers. |
