#!/bin/sh
set -eu

: "${APP_KEY:?Set APP_KEY in the Render environment.}"
: "${CPDO_ADMIN_PASSWORD:?Set CPDO_ADMIN_PASSWORD in the Render environment.}"

php artisan migrate --force
php artisan db:seed --force

exec php artisan serve --host=0.0.0.0 --port="${PORT:-10000}"
