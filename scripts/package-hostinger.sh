#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
STAMP="$(date +%Y-%m-%d)"
OUT="$ROOT/deploy/dist"
PKG="attendlypro-deploy-$STAMP"

echo "==> Building frontend..."
cd "$ROOT"
npm ci --silent 2>/dev/null || npm install --silent
npm run build

echo "==> Installing PHP dependencies (production)..."
composer install --no-dev --optimize-autoloader --no-interaction --no-scripts --quiet

echo "==> Preparing package..."
rm -rf "$OUT/$PKG"
mkdir -p "$OUT/$PKG/laravel" "$OUT/$PKG/public_html"

rsync -a \
  --exclude 'node_modules' \
  --exclude '.git' \
  --exclude 'public' \
  --exclude 'deploy/dist' \
  --exclude 'backups' \
  --exclude 'tests' \
  --exclude '.env' \
  --exclude '.env.*' \
  --exclude 'storage/logs/*' \
  --exclude 'storage/app/private/*' \
  --exclude 'storage/app/public/*' \
  --exclude 'storage/framework/cache/data/*' \
  --exclude 'storage/framework/sessions/*' \
  --exclude 'storage/framework/views/*' \
  "$ROOT/" "$OUT/$PKG/laravel/"

# Keep storage structure
mkdir -p "$OUT/$PKG/laravel/storage/logs"
mkdir -p "$OUT/$PKG/laravel/storage/framework/"{cache/data,sessions,views}
touch "$OUT/$PKG/laravel/storage/logs/.gitkeep"

cp "$ROOT/deploy/.env.hostinger.example" "$OUT/$PKG/laravel/.env.hostinger.example"
cp "$ROOT/deploy/HOSTINGER.md" "$OUT/$PKG/README-DEPLOY.md"

# public_html = Laravel public + Hostinger index.php
rsync -a "$ROOT/public/" "$OUT/$PKG/public_html/"
cp "$ROOT/deploy/hostinger/public_html/index.php" "$OUT/$PKG/public_html/index.php"

cd "$OUT"
zip -rq "$PKG.zip" "$PKG"
ls -lh "$PKG.zip"

echo ""
echo "Done. Upload and extract: deploy/dist/$PKG.zip"
echo "See README-DEPLOY.md inside the zip."
