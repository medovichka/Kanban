#!/bin/sh
set -u

cd /var/www/html

while [ ! -f vendor/autoload.php ]; do
    sleep 2
done

while :; do
    php bin/cron.php --tick || echo "cron tick завершился с ошибкой, продолжаю" >&2
    sleep 60
done
