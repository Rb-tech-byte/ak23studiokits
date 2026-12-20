#!/usr/bin/env bash
# =============================================================================
# AK23 Studio Kits - Automated cPanel Server Deployment Script
# =============================================================================
# Runs directly on the cPanel server (via GitHub Actions SSH, cPanel Git, or CLI):
#   1. Fetches latest changes from GitHub and resets tracked files cleanly
#   2. Cleans old/deleted codebase files while preserving .env, uploads/, storage/, vendor/
#   3. Syncs prebuilt JS/CSS from dist/assets/ -> assets/ (removing stale hashes)
#   4. Verifies prebuilt root /vendor/ directory (NO server-side builds or composer install)
#   5. Runs automated database backup + idempotent migrations (database/migrate.php)
#   6. Enforces Linux POSIX permissions (0755 dirs, 0644 files)
#   7. Verifies live API health & RapiDoc API docs endpoints
#
# Usage on cPanel server:
#   bash scripts/deploy_cpanel.sh
#   GIT_BRANCH=main APP_DIR=~/public_html bash scripts/deploy_cpanel.sh
# =============================================================================

set -euo pipefail

APP_DIR="${APP_DIR:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"
GIT_BRANCH="${GIT_BRANCH:-main}"
SKIP_GIT_PULL="${SKIP_GIT_PULL:-0}"
SKIP_DB_MIGRATE="${SKIP_DB_MIGRATE:-0}"
HEALTH_URL="${HEALTH_URL:-https://ak23studiokits.com/api/v1/health}"
DOCS_URL="${DOCS_URL:-https://ak23studiokits.com/api/v1/docs/}"

# Prefer cPanel's EA-PHP 8.3/8.2 if available, otherwise fallback to php
if [ -z "${PHP_BIN:-}" ]; then
  if [ -x "/usr/local/bin/ea-php83" ]; then
    PHP_BIN="/usr/local/bin/ea-php83"
  elif [ -x "/usr/local/bin/ea-php82" ]; then
    PHP_BIN="/usr/local/bin/ea-php82"
  else
    PHP_BIN="$(command -v php || echo php)"
  fi
fi

echo "======================================================================"
echo "AK23 STUDIO KITS - AUTOMATED CPANEL DEPLOYMENT"
echo "======================================================================"
echo "[*] App Directory : ${APP_DIR}"
echo "[*] Git Branch    : ${GIT_BRANCH}"
echo "[*] PHP Binary    : ${PHP_BIN}"
echo "[*] Timestamp     : $(date -u '+%Y-%m-%d %H:%M:%S UTC')"

cd "${APP_DIR}"

# -----------------------------------------------------------------------------
# 1. Fetch latest codebase from Git & clean old/removed codebase files
# -----------------------------------------------------------------------------
if [ "${SKIP_GIT_PULL}" != "1" ] && [ -d ".git" ]; then
  echo ""
  echo "[1/6] Fetching latest code from origin/${GIT_BRANCH}..."
  git fetch origin "${GIT_BRANCH}" --prune
  git reset --hard "origin/${GIT_BRANCH}"

  echo "[2/6] Cleaning stale codebase files (preserving .env, uploads, storage, root /vendor)..."
  git clean -fd \
    -e .env \
    -e .env.production \
    -e .env.local \
    -e uploads/ \
    -e storage/ \
    -e /vendor/ \
    -e .well-known/ \
    -e cgi-bin/ \
    -e error_log \
    -e php.ini \
    -e .user.ini
else
  echo "[1/6] Skipping git pull (SKIP_GIT_PULL=${SKIP_GIT_PULL} or no .git directory)."
fi

# -----------------------------------------------------------------------------
# 2. Sync fresh dist/assets/* -> /assets/ (removing old hashed JS/CSS files)
# -----------------------------------------------------------------------------
echo ""
echo "[3/6] Updating root /assets/ from dist/assets/..."
if [ -d "dist/assets" ]; then
  mkdir -p assets
  # Remove only top-level hashed JS/CSS/map files in assets/, preserving Payment-icon, branding, img
  find assets -maxdepth 1 -type f \( -name '*.js' -o -name '*.css' -o -name '*.map' \) -delete
  cp -rf dist/assets/* assets/
  echo "  [+] Synced dist/assets/* -> assets/"
else
  echo "  [WARN] dist/assets not found; skipping asset sync."
fi

# -----------------------------------------------------------------------------
# 3. Verify prebuilt PHP Composer vendor/ (no server-side builds)
# -----------------------------------------------------------------------------
echo ""
echo "[4/6] Verifying prebuilt PHP Composer dependencies (no server-side build)..."
if [ -d "vendor" ] && [ -f "vendor/autoload.php" ]; then
  echo "  [OK] Prebuilt vendor/autoload.php found."
else
  echo "  [WARN] Prebuilt vendor/autoload.php missing — ensure vendor/ was synced from dev/CI!"
fi

# -----------------------------------------------------------------------------
# 4. Run automated database backup & migrations
# -----------------------------------------------------------------------------
echo ""
echo "[5/6] Running database backup & migrations..."
if [ "${SKIP_DB_MIGRATE}" != "1" ] && [ -f "database/migrate.php" ]; then
  "${PHP_BIN}" database/migrate.php --backup
else
  echo "  [INFO] Skipping DB migrations (SKIP_DB_MIGRATE=${SKIP_DB_MIGRATE})."
fi

# -----------------------------------------------------------------------------
# 5. Enforce POSIX permissions & ensure runtime directories exist
# -----------------------------------------------------------------------------
echo ""
echo "[6/6] Enforcing POSIX permissions & checking health..."
mkdir -p storage/cache/ratelimit storage/backups storage/keys uploads/products uploads/reviews uploads/files uploads/ads uploads/mic-tests/audio uploads/mic-tests/images

# Fix permissions across application code (skip .git and huge uploads trees if already writable)
find api assets dashboard database dist public scripts src storage -type d -exec chmod 0755 {} + 2>/dev/null || true
find api assets dashboard database dist public scripts src -type f -exec chmod 0644 {} + 2>/dev/null || true
chmod 0755 scripts/*.sh 2>/dev/null || true
chmod 0600 .env .env.production storage/jwt_secret.key storage/keys/*_private.pem 2>/dev/null || true

# Clear transient rate-limit cache
find storage/cache/ratelimit -type f -name '*.cache' -delete 2>/dev/null || true

# Verify production APP_ENV flag (never prints secret values)
if [ -f ".env" ]; then
  if grep -Eq '^APP_ENV=["'\'']?production["'\'']?$' .env; then
    echo "  [OK] APP_ENV=production configured in .env"
  else
    echo "  [WARN] Set APP_ENV=production in .env to enable error masking, minified JSON, and disable /oauth/sample-signature."
  fi
fi

# Verify self-hosted RapiDoc API docs assets exist
if [ -f "api/v1/docs/index.html" ] && [ -f "api/v1/docs/openapi.json" ] && [ -f "api/v1/docs/vendor/rapidoc-min.js" ]; then
  echo "  [OK] RapiDoc API docs bundle present (api/v1/docs/vendor/rapidoc-min.js)"
else
  echo "  [WARN] Missing RapiDoc API docs files in api/v1/docs/!"
fi

# Health & API docs HTTP checks
if command -v curl >/dev/null 2>&1; then
  if [ -n "${HEALTH_URL}" ]; then
    echo "  [*] Checking ${HEALTH_URL}..."
    if curl -fsS --max-time 10 "${HEALTH_URL}" | grep -q '"healthy"'; then
      echo "  [OK] Live health check passed!"
    else
      echo "  [WARN] Health check did not return 'healthy' (check .env or Apache config)."
    fi
  fi
  if [ -n "${DOCS_URL}" ]; then
    echo "  [*] Checking ${DOCS_URL}..."
    DOCS_STATUS="$(curl -sS -o /dev/null -w '%{http_code}' --max-time 10 "${DOCS_URL}" || echo '000')"
    if [ "${DOCS_STATUS}" = "200" ]; then
      echo "  [OK] RapiDoc API docs endpoint reachable (HTTP 200)!"
    else
      echo "  [WARN] RapiDoc API docs returned HTTP ${DOCS_STATUS}."
    fi
  fi
fi

echo ""
echo "======================================================================"
echo "[SUCCESS] Deployment completed at $(date -u '+%Y-%m-%d %H:%M:%S UTC')"
echo "======================================================================"

