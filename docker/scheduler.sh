#!/bin/sh
# Планировщик: раз в минуту тик cron. Зависимости ставит php-контейнер,
# здесь только ждём их появления, чтобы не отвечать за установку дважды.
set -u

cd /var/www/html

while [ ! -f vendor/autoload.php ]; do
    sleep 2
done

if [ -z "${APP_KEY:-}" ] && [ -f db/app.key ]; then
    APP_KEY=$(cat db/app.key)
    export APP_KEY
fi

while :; do
    php bin/cron.php --tick || echo "cron tick завершился с ошибкой, продолжаю" >&2
    sleep 60
done
