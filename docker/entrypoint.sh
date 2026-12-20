#!/bin/sh
set -e

# Config, routes and events are cached from the .env Compose passed in, so a changed .env
# takes effect when the container is recreated. Views are not cached here: the compiled
# views live in the shared storage volume and php-fpm's workers recompile them as www-data.
php artisan config:cache
php artisan route:cache
php artisan event:cache

exec "$@"
