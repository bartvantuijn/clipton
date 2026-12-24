#!/bin/sh
set -eu

: "${APP_KEY:?Set a persistent APP_KEY before starting Clipton}"
until nc -z "$DB_HOST" "$DB_PORT"; do
    sleep 2
done

chown clipton:clipton storage/app
gosu clipton php artisan migrate --force
gosu clipton php artisan optimize
exec gosu clipton supervisord -c /srv/www/docker/config/supervisord.conf
