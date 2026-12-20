# Dockerize DopaDash for Local Development

Add Docker Compose with NPM integration so the dev environment runs in containers behind a local domain like `dopadash.test`.

## What we'd create

- **`Dockerfile`** — PHP 8.3 image with sqlite3 extension, Composer, and Node 20
- **`docker-compose.yml`** — Two services on the `npm-network`:
  - `dopadash-php` — runs `php -S 0.0.0.0:8080 -t public` (PHP backend)
  - `dopadash-vite` — runs `npm run dev` (Vite dev server on port 5173, proxies `/api` and `/oauth` to PHP)
- **`.dockerignore`** — exclude `node_modules/`, `vendor/`, `.git/`
- **Update `README.md`** — add Docker dev instructions

## NPM integration

- Both services join the external `npm-network` so NPM can reach them
- In NPM, create a proxy host: `dopadash.test` → `dopadash-vite:5173` (dev) or `dopadash-php:8080` (production)
- Add `dopadash.test` to `/etc/hosts` pointing to `127.0.0.1`
- Vite config updated to allow the `dopadash.test` host for HMR

## Key details

- Source code is bind-mounted — edits on host are reflected instantly
- `vendor/` and `node_modules/` use named volumes (installed inside containers, not on host)
- SQLite DB file (`secure/dashboard.db`) persists via bind mount
- `.env` file is passed through to the PHP container
- No changes to existing application logic — Docker is purely additive

## Developer workflow after setup

```bash
# First time / after dependency changes
docker compose up --build

# Normal startup
docker compose up

# Run tests
docker compose exec dopadash-php vendor/bin/phpunit
docker compose exec dopadash-vite npx vitest run
```

## One-time manual steps

1. Add to `/etc/hosts`: `127.0.0.1 dopadash.test`
2. In NPM UI, add proxy host: `dopadash.test` → `dopadash-vite` port `5173`

## Files changed

| File | Action |
|------|--------|
| `Dockerfile` | Create |
| `docker-compose.yml` | Create |
| `.dockerignore` | Create |
| `vite.config.js` | Add `dopadash.test` to allowed hosts for HMR |
| `README.md` | Update with Docker instructions |
