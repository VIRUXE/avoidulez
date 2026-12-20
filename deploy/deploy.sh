#!/usr/bin/env bash
# Update the site on the server. Run from the checkout: bash deploy/deploy.sh
# Needs a filled-in .env (APP_ENV=production, APP_DEBUG=false, APP_URL, DB_*).
set -euo pipefail
cd "$(dirname "$0")/.."

if grep -q '^APP_ENV=local' .env; then
    echo "Refusing to deploy: .env says APP_ENV=local." >&2
    exit 1
fi

# The checkout belongs to the web server's user; root may still update it.
git -c safe.directory="$PWD" pull --ff-only
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
pnpm install --frozen-lockfile
pnpm run build
# Only the build needs these, and the server is short of disk.
rm -rf node_modules
php artisan migrate --force
php artisan filament:assets
php artisan optimize
chown -R www-data:www-data storage bootstrap/cache

# Keep the scheduler running so scheduled jobs (the daily camera refresh) fire.
existing=$(crontab -u www-data -l 2>/dev/null || true)
{ echo "$existing" | grep -v 'php artisan schedule:run' || true
  echo "* * * * * cd $PWD && php artisan schedule:run >> /dev/null 2>&1"
} | crontab -u www-data -

if [ ! -f public/graph/manifest.json ]; then
    echo "Note: public/graph is empty. Copy the road graph there (see README)." >&2
fi
echo "Deployed $(git -c safe.directory="$PWD" rev-parse --short HEAD)."
