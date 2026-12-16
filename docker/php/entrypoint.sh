#!/bin/sh
# Подготовка каталога приложения при старте контейнера.
# Цель: свежий клон после `docker compose up -d` работает без ручных шагов —
# зависимости, ключ шифрования и миграции становятся здесь.
set -eu

cd /var/www/html

mkdir -p db db/seeds logs

if [ ! -f vendor/autoload.php ]; then
    echo "entrypoint: установка composer-зависимостей (первый запуск)…"
    composer install --no-interaction --prefer-dist --no-progress
fi

# APP_KEY нужен шифрованию конфига (Config::load разбирает enc:-значения).
# Если ключ не задан в .env — генерируем и сохраняем его в db/app.key,
# чтобы значение не менялось при пересоздании контейнера.
if [ -z "${APP_KEY:-}" ]; then
    if [ ! -f db/app.key ]; then
        php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;' > db/app.key
        echo "entrypoint: сгенерирован APP_KEY (db/app.key)"
    fi
    APP_KEY=$(cat db/app.key)
    export APP_KEY
fi

chown -R www-data:www-data vendor db logs

# Миграции идемпотентны: phinx применяет только непримененные.
if [ "${1:-}" = "php-fpm" ]; then
    php bin/console.php migrate
fi

exec "$@"
