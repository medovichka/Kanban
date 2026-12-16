FROM php:8.5-fpm

ARG UID=1000
ARG GID=1000

# libicu нужен intl, libzip — zip, pdo_sqlite — сама БД,
# apcu — счётчики метрик приложения (PHP shared-nothing, без общего кэша
# счётчики разъезжаются по воркерам php-fpm).
# unzip нужен composer'у для распаковки дистрибутивов (ZipDownloader).
# -dev-пакеты нужны только на время сборки расширений; runtime-библиотеки
# (libicu*, libzip*, libsqlite3*) остаются, иначе intl/zip/pdo_sqlite не загрузятся.
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        unzip \
        libicu-dev \
        libzip-dev \
        libsqlite3-dev \
    && docker-php-ext-install -j"$(nproc)" intl zip pdo_sqlite \
    && pecl install apcu \
    && docker-php-ext-enable apcu \
    && apt-get purge -y --auto-remove libicu-dev libzip-dev libsqlite3-dev \
    && apt-get install -y --no-install-recommends libicu76 libzip5 \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_HOME=/tmp/composer

COPY docker/php/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

WORKDIR /var/www/html

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php-fpm"]
