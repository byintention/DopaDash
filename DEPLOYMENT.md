# DopaDash — Deployment Guide for Shared Hosting

Deploying to a subdomain on shared hosting (cPanel, Plesk, or similar).

## Prerequisites

- **PHP 8.3+** with:
  - SQLite3
  - mbstring
  - curl
  - json
- **Apache** with `mod_rewrite`
- **SSH or FTP** access
- **Composer** on the server, or upload a locally built `vendor/` folder
- **Node.js 20 and npm** on your local machine (production assets are built locally)

The app does not use PDO. SQLite is opened via PHP's `SQLite3` class. The database file is always `secure/dashboard.db` (there is no `DB_PATH` setting).

## Step 1: Build Assets Locally

```bash
cd Dashboard
npm ci
npm run build
```

This writes hashed JS/CSS plus `public/assets/.vite/manifest.json`. Production pages load those files. If `APP_ENV=development`, the app tries Vite on localhost instead — that will fail on the server.

## Step 2: Production `.env`

Create `.env` in the project root (not inside `public/`):

```bash
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-subdomain.example.com
APP_SECRET_KEY=your-random-secret-key-here-min-32-chars
APP_TIMEZONE=UTC
SESSION_LIFETIME=7200

# Basecamp widget (optional)
BASECAMP_CLIENT_ID=your_client_id
BASECAMP_CLIENT_SECRET=your_client_secret
BASECAMP_REDIRECT_URI=https://your-subdomain.example.com/oauth/basecamp/callback

# WordPress CVE widget (optional)
MAINWP_URL=https://mainwp.example.com
MAINWP_API_KEY=your_mainwp_api_key
```

For the WordPress CVE widget, `MAINWP_URL` is the MainWP Dashboard base URL (no `/index.php`). The widget reads a cached report; it never calls MainWP or WPVulnerability during a page request.

Add a cron job for the refresh command (the schedule should match how often you want the report updated):

```cron
15 7 * * 1-5 cd /home/username/subdomain.example.com && /usr/bin/php bin/refresh-wp-vulns.php
```

The job reads `.env`, updates the MainWP inventory, checks plugin vulnerabilities, and atomically replaces the report under `storage/cache/wp-vulns/`. A failed refresh keeps the previous report visible and records the error in the widget. Do not expose that directory through the web server.

Generate `APP_SECRET_KEY`:

```bash
openssl rand -base64 32
```

## Step 3: Install PHP Dependencies

SSH:

```bash
composer install --no-dev --optimize-autoloader
```

If Composer is not on the server, run that locally (PHP 8.3) and upload `vendor/`.

## Step 4: Upload Files

Document root **must** be `public/`. Keep the rest of the project one level above it.

Upload:

```
/home/username/subdomain.example.com/
├── bin/
│   └── refresh-wp-vulns.php
├── config/
├── public/              # web root
│   ├── .htaccess
│   ├── index.php
│   └── assets/          # output of npm run build
├── secure/              # not web-accessible
├── src/
├── storage/             # not web-accessible (WordPress CVE cache)
├── templates/
├── vendor/
├── .env
└── composer.json
```

Do **not** upload `node_modules/`, `tests/`, `.cursor/`, `obsolete/`, or `bc3-api-master/`. `resources/` is not required after a successful `npm run build`.

There is no project-root `.htaccess`. Rewrites live in `public/.htaccess`.

### Document root

- **Option A (recommended):** Set the subdomain document root to `…/subdomain.example.com/public`
- **Option B:** Only if you cannot change the document root — see Alternative Setup below. It is easy to get wrong.

## Step 5: File Permissions

```bash
chmod 755 secure/ src/cache src/cache/rss storage storage/cache
chmod 644 public/.htaccess .env
chown www-data:www-data secure/ src/cache/rss   # or your PHP user
```

The SQLite file is created on first request. Do not chmod a `dashboard.db` that does not exist yet. The web user must be able to create and write `secure/dashboard.db` (and WAL/SHM siblings).

RSS feed cache is written under `src/cache/rss/`. The WordPress CVE report is written under `storage/cache/wp-vulns/` by the CLI cron job and must be readable by the web server user. Run the cron job as the same user where possible, or make the directory and files readable by both.

## Step 6: Verify `public/.htaccess`

It should already contain:

```apache
RewriteEngine On
RewriteBase /

# Handle API routes
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule ^api/(.*)$ index.php [QSA,L]

# Handle all other requests
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule ^(.*)$ index.php [QSA,L]
```

## Step 7: Enable HTTPS

In `public/.htaccess`, uncomment:

```apache
RewriteCond %{HTTPS} off
RewriteRule ^(.*)$ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]
```

Most hosts offer Let's Encrypt in the control panel.

## Step 8: First Request

Visit:

```
https://your-subdomain.example.com
```

The database is created automatically.

**First-run login:**

- Username: `admin`
- Bootstrap password: `admin123`

The dashboard stays blocked until you set a new password (minimum 10 characters). Do not leave the bootstrap password in place.

## Step 9: Test Deployment

- [ ] Homepage loads (no Vite/localhost asset URLs)
- [ ] Login works and the password-change screen appears
- [ ] Widgets render
- [ ] Settings save
- [ ] No JavaScript console errors
- [ ] Database writes work (add a habit or goal)
- [ ] HTTPS works if enabled
- [ ] RSS widget can refresh (cache directory writable)
- [ ] WordPress CVE cron job runs and the widget shows a report

## Alternative Setup (If You Can't Change Document Root)

Prefer Option A. `public/index.php` loads `vendor/`, `src/`, `config/`, `secure/`, `.env`, and `templates/` via `__DIR__ . '/../…'`. Flattening `public/` into the web root means every one of those paths must be rewritten, and `secure/` must stay **outside** the web root or blocked from HTTP access.

If you still flatten:

1. Move `public/` contents to the web root.
2. Keep `config/`, `src/`, `secure/`, `templates/`, and `vendor/` beside `index.php` **or** update every `__DIR__ . '/../'` path in `index.php` to match.
3. Confirm `https://your-subdomain.example.com/secure/dashboard.db` is **not** downloadable.

## Troubleshooting

### 500 Internal Server Error

- Permissions on `.htaccess` and `secure/`
- PHP version is 8.3+ (`php -v`)
- Apache error log
- `mod_rewrite` enabled

### Database Errors

- `secure/` writable by the PHP user
- SQLite3 extension installed (`php -m | grep sqlite`)

### Assets 404 / site looks unstyled

- Ran `npm run build` before upload
- Uploaded `public/assets/` including `.vite/manifest.json`
- Document root is `public/`
- `APP_ENV=production` (not `development`)

### Blank page

- Set `APP_DEBUG=true` briefly (this enables PHP `display_errors`), then set it back to `false`
- PHP error log
- Extensions listed in Prerequisites

### Basecamp widget

- `BASECAMP_CLIENT_ID` / `BASECAMP_CLIENT_SECRET` set
- `BASECAMP_REDIRECT_URI` matches the live URL and the Basecamp integration

### WordPress CVE widget

- `MAINWP_URL` and `MAINWP_API_KEY` set in `.env`
- `php bin/refresh-wp-vulns.php` runs without errors
- `storage/cache/wp-vulns/` is outside the web root and readable by the PHP web user
- Cron uses the PHP CLI binary with the required curl and json extensions

## Security Checklist

- [ ] Bootstrap admin password replaced
- [ ] `APP_ENV=production` and `APP_DEBUG=false`
- [ ] `APP_SECRET_KEY` is 32+ random characters
- [ ] `.env` is not inside the web root (or is blocked by `public/.htaccess`)
- [ ] HTTPS enabled and forced
- [ ] `secure/` is not web-accessible
- [ ] Permissions are not `777`
- [ ] Regular backups of `secure/dashboard.db`

## Updating

1. Pull locally
2. `npm run build`
3. Upload changed PHP/templates plus `public/assets/`
4. If `composer.json` changed: `composer install --no-dev --optimize-autoloader`
5. Hard-refresh the browser and test

Do not upload `secure/dashboard.db` from your laptop; that would overwrite production data.

## Backup

Backup `secure/dashboard.db` (and `-wal`/`-shm` if present) and `.env`. Widget data lives in SQLite, not a `widget-data/` folder.

```bash
tar -czf dopadash-backup-$(date +%Y%m%d).tar.gz secure/ .env
```

## Support

- Development setup: `README.md`
- Server PHP error log
- Confirm PHP 8.3 and Node 20 for the local build
