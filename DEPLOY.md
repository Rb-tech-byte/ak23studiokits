# AK23 Studio Kits — Automated CI/CD Deployment Guide (cPanel)

Every `git push origin main` ships a **clean, ready-to-run build** — **no server-side builds** (`npm` or `composer install`) ever run on cPanel. Frontend assets (`dist/` & `assets/`) and RapiDoc (`api/v1/docs/vendor/`) are prebuilt in dev, root Composer `vendor/` is synced prebuilt, stale code files are cleaned (while preserving `.env`, `uploads/`, and `storage/`), the MySQL database is backed up, and pending migrations are applied.

---

## Option A: Fully Automatic Push-to-Deploy (GitHub Actions → cPanel SSH) — Recommended

### 1. One-Time GitHub Repository Secrets
In GitHub, go to **Settings → Secrets and variables → Actions → New repository secret** and add:

| Secret Name | Required | Example / Description |
|---|---|---|
| `CPANEL_HOST` | Yes | Your cPanel server hostname or IP (e.g. `ak23studiokits.com` or `server123.hosting.com`) |
| `CPANEL_USER` | Yes | Your cPanel username (e.g. `ak23studiokits`) |
| `CPANEL_SSH_KEY` | Yes | Private SSH key authorized in cPanel (**cPanel → SSH Access → Manage SSH Keys**) |
| `CPANEL_SSH_PORT` | Optional | SSH port if your host doesn't use `22` (e.g. `2222` or `7822`) |
| `CPANEL_DEPLOY_PATH` | Optional | Target folder relative to home dir (default: `public_html`) |
| `HEALTH_URL` | Optional | Health endpoint URL (default: `https://ak23studiokits.com/api/v1/health`) |
| `DOCS_URL` | Optional | API docs endpoint URL (default: `https://ak23studiokits.com/api/v1/docs/`) |

### 2. One-Time Server Preparation
Make sure your cPanel `public_html/.env` has:
- Production database credentials (`DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`)
- `SITE_URL="https://ak23studiokits.com"`
- `APP_ENV="production"` *(enables production error masking, minified JSON responses, and disables `/api/v1/oauth/sample-signature`)*

The CI/CD pipeline **never overwrites** `.env`, `uploads/`, or `storage/`. Also confirm `Xdebug` is disabled in cPanel PHP 8.3.

### 3. Deploy!
Just push to `main`:
```bash
git push origin main
```
GitHub Actions (`.github/workflows/deploy-cpanel.yml`) will automatically build, verify, sync, clean stale files, run `php database/migrate.php --backup`, and verify `/api/v1/health`.

---

## Option B: Server-Side Git Pull (`scripts/deploy_cpanel.sh` or `.cpanel.yml`)

If you also clone the repo directly on cPanel (via **cPanel → Git™ Version Control** or SSH):
- Clicking **Deploy HEAD Commit** in cPanel runs `.cpanel.yml` automatically.
- Or run directly via SSH / cPanel Cron Job:
  ```bash
  cd ~/public_html && bash scripts/deploy_cpanel.sh
  ```

---

## API Documentation Portal (Self-Hosted RapiDoc)

Interactive OpenAPI 3.0 documentation is served at `/api/v1/docs/` using the self-hosted RapiDoc web component (`api/v1/docs/vendor/rapidoc-min.js`) and `api/v1/docs/openapi.json` (API `v1.2.0`).
- Root Composer `/vendor/` is anchored in `.gitignore`, `.cpanel.yml`, and `scripts/deploy_cpanel.sh` so `api/v1/docs/vendor/` is always deployed and never skipped or deleted.
- CI verifies that `index.html`, `openapi.json`, and `vendor/rapidoc-min.js` are present and valid JSON before deployment.

---

## How Database Updates Work (Zero Data Loss)

Never import full SQL dumps over production (that would erase live orders and users). Instead:
1. All 59 baseline tables live in `database/migrations/000_baseline_schema.sql` (`CREATE TABLE IF NOT EXISTS`).
2. `001_standardize_collation_utf8mb4.sql` standardizes all mismatched tables to `utf8mb4_unicode_ci`.
3. Whenever you need a new table or column, add a numbered file in `database/migrations/`, e.g.:
   ```sql
   -- database/migrations/002_add_mic_share_count.sql
   ALTER TABLE products ADD COLUMN IF NOT EXISTS share_count INT NOT NULL DEFAULT 0;
   ```
3. Commit and push to `main`. On deploy, `php database/migrate.php --backup`:
   - Saves a compressed `mysqldump` backup in `storage/backups/` (keeping the last 5).
   - Tracks applied files in the `schema_migrations` table.
   - Runs **only new, unapplied** migrations in order.

Useful local/server commands:
```bash
php database/migrate.php --status    # See applied vs pending migrations
php database/migrate.php --dry-run   # Preview what would run
php database/migrate.php --backup    # Backup DB & apply pending migrations
```

