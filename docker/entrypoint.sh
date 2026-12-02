#!/bin/sh
# Caches config, routes and events from the container's environment, then runs the given command.
set -e

php artisan config:cache
php artisan route:cache
php artisan event:cache

exec "$@"
