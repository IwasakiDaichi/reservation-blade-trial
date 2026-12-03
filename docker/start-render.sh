#!/bin/sh
set -eu

: "${APP_KEY:?Set APP_KEY in the Render environment.}"
: "${CPDO_ADMIN_EMAIL:?Set CPDO_ADMIN_EMAIL in the Render environment.}"
: "${CPDO_ADMIN_PASSWORD:?Set CPDO_ADMIN_PASSWORD in the Render environment.}"

if ! php artisan migrate --force; then
    printf '%s\n' 'ERROR: Database migrations failed; Apache will not start.' >&2
    exit 1
fi

if ! php artisan db:seed --force; then
    printf '%s\n' 'ERROR: Database seeding failed; Apache will not start.' >&2
    exit 1
fi

exec apache2-foreground
