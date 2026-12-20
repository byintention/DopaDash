# DopaDash agent harness

PHP 8.3 backend, Vue 3 + Vite frontend, SQLite. Widgets are a PHP class in `src/Services/Widgets/` plus a Vue component in `resources/js/components/widgets/`.

The harness is Cursor-only: `AGENTS.md` plus `.cursor/rules/`. Plans live in `.cursor/plans/`. Extra context exclusions are in `.cursorignore`.

## Before editing

- Search with Grep or Read before changing behaviour. Do not invent Basecamp API calls, SQLite queries, or new libraries.
- Check `composer.json` and `package.json` before adding dependencies.
- Secrets live in `.env` only. Never commit `.env`, `secure/dashboard.db*`, `.cursor/debug.log`, or RSS cache JSON.

## UI

Pico.css for primitives. Extra look goes in `resources/css/main.css`. Do not add `style=""` or `:style` to elements — add or reuse a class instead.

## Tests

After any logic change:

1. Add or update a test (PHPUnit under `tests/Unit` for `src/**`, Vitest under `resources/js/**/__tests__` for Vue/JS).
2. Run the matching suite: `composer test` or `vendor/bin/phpunit`, and `npm test`.
3. Do not ask for manual testing until the automated tests pass.

PHPUnit uses `tests/bootstrap.php`. It must not open `secure/dashboard.db` or call `session_start()`. Use mocks or `new SecureDashboardDB(':memory:')`.

CI (`.gitea/workflows/tests.yml`) runs PHPUnit on PHP 8.3 and Vitest on Node 20. Failures must fail the job.

## Changelog

After every feature, behaviour change, or harness change, add a `## YYYY-MM-DD` heading to `docs/CHANGELOG.md` (today's date) with a short bullet summary of what changed and why. Append to today's heading if one already exists. Do not skip this because the change looks small.
