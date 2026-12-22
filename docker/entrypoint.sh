#!/bin/sh
# Prepares the app each time the container starts, then runs the web server.
set -e

if [ "$1" = "frankenphp" ]; then
    php artisan migrate --force
    php artisan db:seed --class=RolesAndPermissionsSeeder --force
    php artisan optimize
fi

exec "$@"
