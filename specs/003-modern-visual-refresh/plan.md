# Plan 003 — Modern visual refresh

Mostly CSS in `public/assets/css/app.css`, plus:
- `public/assets/images/pediacare-logo.png` (640 px wide) and `pediacare-mark.png` (128 px favicon), made from the owner's logo file.
- `views/partials/sidebar.php` and `views/auth/login.php`: the text logo is replaced by the logo image.
- `views/layouts/main.php`: favicon link, `theme-color`, CSS version `?v=9`.
- `care-record.svg` recoloured to the palette.

## Tokens
| Token | Value | Use |
|-------|-------|-----|
| `--ink` | `#122056` | text (owner palette) |
| `--primary` | `#5b65dc` | buttons, links, active bar (owner palette) |
| `--primary-hover` | `#4a53c9` | button hover (white text 6.2:1) |
| `--primary-soft` | `#eeeffd` | secondary buttons, active menu item (owner palette) |
| `--primary-ink` | `#4a53c9` | accent text on `--primary-soft` (5.5:1) |
| `--canvas` | `#fafafd` | page background (owner palette) |
| `--surface`, `--nav` | `#ffffff` | cards and sidebar (owner palette) |
| `--muted` | `#5a6283` | secondary text |
| `--border` | `#e4e6f5` | dividers |

Type: system UI fonts (works offline); headings prefer the rounded system face to echo the logo.

## Approach
1. Replace hard-coded tints with tokens or indigo equivalents.
2. Add a final screen-only block for the sidebar, logo, cards and buttons.
3. Test: `tests/Unit/VisualRefreshTest.php` checks AC-23 to AC-25.

## Sidebar and account (§3.3)
- `--sidebar: #122056`, text `#c9cdee` (10.9:1), muted `#9ba1d0` (6.6:1); active item white on `--primary`.
- `View::share()` supplies `account` and `layoutCsrfToken` to every layout render, so the sidebar can
  show the person and a POST `/logout` form with a CSRF token.
- `layout.js` reads `localStorage['pediacare.sidebar']` before paint and toggles `html.sidebar-collapsed`;
  the toggle button stays `hidden` until the script runs, so it never appears without working.
- Tests: `tests/Unit/VisualRefreshTest.php` (AC-29).
