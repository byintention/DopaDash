# Changelog

## 2026-12-21

- Added the WordPress CVE widget: reads a cached report of MainWP plugin versions joined against WPVulnerability records, filters by a per-user CVSS threshold, marks inactive installations, and shows degraded/partial refresh warnings while retaining the last good report on failure.
- Added `bin/refresh-wp-vulns.php` for the scheduled refresh, plus `MAINWP_URL` / `MAINWP_API_KEY` configuration, deployment/cron notes, and isolated PHPUnit/Vitest coverage for matching, clients, sync, widget output, and UI states.
- Fixed the iCal widget failing to show newly added feeds: the backend now reads both `{ feeds: [...] }` and legacy plain feed lists, the frontend keeps feeds in a stable array, and tests cover the saved shape and add-feed flow.
- Left-aligned the Basecamp widget's "Not connected to Basecamp" message inside the centred empty state.
- Styled the Basecamp "Connect Basecamp" link as a Pico primary button using `role="button"`.
- Bundled Pico's colour utility stylesheet locally and imported it with the app CSS, so logout buttons, calendar time pills, goal marks, and info messages pick up `pico-background-*` classes and `--pico-color-*` variables in local Vite and production builds without relying on a CDN.
- Rounded the calendar and goals pills to match the CVE badge, and switched the CVE severity badge and RSS source pills to `<mark>` markup.
- Changed RSS feed item titles to regular font weight.
- Narrowed the Goals widget timescale column to fit its pill content.

## 2026-12-20

- Added a manual GitHub Actions deployment workflow (`.github/workflows/deploy-live.yml`) that builds Composer and Vite assets, then deploys the production tree over FTPS using the `LIVE_FTP_USERNAME` / `LIVE_FTP_PASSWORD` repository secrets while excluding dev files, local `.env`, databases, and caches.

## 2026-12-18

- Fixed the production asset lookup in `templates/dashboard.php`: Vite writes the manifest entry as `js/main.js`, not `resources/js/main.js`, so production pages would have loaded no JS/CSS. Added a test validating the manifest entry/files and the fresh build without `console.debug`.

## 2026-12-17

- Removed all inline debug logging: the `debugLog()` helper and its call sites in `ApiController`/`BasecampWidget`, every `#region agent log` block writing to `.cursor/debug.log` in the Basecamp OAuth/widget/provider classes (including hardcoded local paths), related timing-only variables, and the two `console.debug()` calls. Turned `APP_DEBUG=false` in `.env` and added a regression test forbidding these debug hooks from returning.
- Disabled public account creation for personal use: removed the unauthenticated `/api/createUser` and `/createUser` routes plus `AuthController::createUser()` and `AuthService::createUser()`. Added `bin/create-user.php` for manual server-side account creation with password-length validation.
- Defaulted the theme to dark when no saved preference exists (previously fell back to the system light/dark preference), and set `data-theme="dark"` on the page shells to avoid a light flash before Vue mounts.
- Settings panel: right-aligned the Close/Save actions, switched the button-colour labels to UK spelling, and replaced the full-width colour input with a compact swatch that shows the current colour (defaulting to the Pico primary when unset).
- RSS widget: replaced each item's full URL with a deterministic coloured source badge (hostname without `www.`), linked to the item.
- Server Status widget: response times now render in a monospace font with tabular numerals.
- Quote widget: halved the quote content box padding (`1rem` → `0.5rem`), then removed the `.quote-content` padding entirely at the user's request.
- Header: removed the border from the light/dark theme toggle button.
- Server Status and Quote widgets: removed their extra bottom spacing (table margin and quote padding) so they sit tighter in their cards.

## 2026-11-20

- Fixed the root font size at 16px and removed the 18px override for viewports ≥1200px, so wide screens no longer scale every rem-based size up.

## 2026-09-14

- Rewrote the styling harness: Pico.css plus `main.css` classes, no `style=""` or `:style` on elements.
- Moved existing widget inline styles into shared and widget classes.
- Documented PHP 8.3 / Node 20, and added a Vitest guard against inline styles.
- Moved Windsurf plans into `.cursor/plans/` and dropped `.windsurf/`; the harness is Cursor-only.
- Added `.cursorignore` for `obsolete/` and `bc3-api-master/` (node_modules is already ignored by Cursor defaults).
- Updated `DEPLOYMENT.md` for PHP 8.3, the real upload tree, `APP_ENV=production`, and SQLite at `secure/dashboard.db`. `APP_DEBUG=false` now disables PHP `display_errors`.

## 2026-09-04

- Made Gitea CI a real gate: PHP 8.3 PHPUnit and Node 20 Vitest, with failures blocking the job.
- Isolated PHPUnit from production SQLite and PHP sessions; `secure/database.php` no longer connects on include.
- Stopped tracking runtime database files, RSS cache, and Cursor debug logs.
- Added `AGENTS.md` and required a dated changelog entry after every feature.
- Aligned Vitest time-tracking and dashboard-save tests with the current widget UI. Immediate dashboard saves now persist even during the initial-load window.
