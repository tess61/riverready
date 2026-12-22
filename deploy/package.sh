#!/usr/bin/env bash
# Builds the frontend and packs everything nuwebspace needs into deploy/out/riverready-deploy.tgz.
# Layout inside: riverready/ (frontend dist), riverready/api (backend/public), riverready/src,
# riverready/config (.htaccess + sample only: the real config.php with the password stays on the server),
# plus riverready-schema.sql (import ONLY on first install: it drops and recreates the two tables).
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT="$ROOT/deploy/out"
STAGE="$OUT/stage"

test -f "$ROOT/frontend/.env.production" || { echo "frontend/.env.production missing (copy .env.production.example)"; exit 1; }

(cd "$ROOT/frontend" && npm run build)

rm -rf "$STAGE" && mkdir -p "$STAGE/riverready/config"
cp -a "$ROOT/frontend/dist/." "$STAGE/riverready/"
cp -a "$ROOT/backend/public/." "$STAGE/riverready/api/"
cp -a "$ROOT/backend/src" "$STAGE/riverready/src"
cp "$ROOT/backend/config/.htaccess" "$ROOT/backend/config/config.sample.php" "$STAGE/riverready/config/"
cp "$ROOT/backend/database/schema.sql" "$STAGE/riverready-schema.sql"

tar -C "$STAGE" -czf "$OUT/riverready-deploy.tgz" riverready riverready-schema.sql
rm -rf "$STAGE"
echo "Package ready: $OUT/riverready-deploy.tgz ($(du -h "$OUT/riverready-deploy.tgz" | cut -f1))"
