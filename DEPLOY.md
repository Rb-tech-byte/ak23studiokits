# AK23 Studio Kits — Automated CI/CD Deployment Guide (cPanel)

Every `git push origin main` automatically builds the React frontend (`dist/` & `assets/`), installs production Composer dependencies (`vendor/`), lints all PHP code, cleans stale code files on cPanel (while preserving `.env`, `uploads/`, and `storage/`), backs up the MySQL database, and runs any pending database migrations.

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

### 2. One-Time Server Preparation
Make sure your cPanel `public_html/.env` has your production database credentials (`DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`) and `SITE_URL="https://ak23studiokits.com"`. The CI/CD pipeline **never overwrites** `.env`, `uploads/`, or `storage/`.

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

## How Database Updates Work (Zero Data Loss)

Never import full SQL dumps over production (that would erase live orders and users). Instead:
1. All 59 baseline tables live in `database/migrations/000_baseline_schema.sql` (`CREATE TABLE IF NOT EXISTS`).
2. Whenever you need a new table or column, add a numbered file in `database/migrations/`, e.g.:
   ```sql
   -- database/migrations/001_add_mic_share_count.sql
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

