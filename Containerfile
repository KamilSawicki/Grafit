ARG PHP_VERSION=8.6
ARG CADDY_VERSION=2.11.9
ARG COMPOSER_VERSION=2.11.2
ARG PHP_EXTENSION_INSTALLER_VERSION=2.13.2
ARG XDEBUG_VERSION=master

FROM docker.io/library/caddy:${CADDY_VERSION}-alpine AS caddy
FROM docker.io/library/composer:${COMPOSER_VERSION} AS composer
FROM docker.io/mlocati/php-extension-installer:${PHP_EXTENSION_INSTALLER_VERSION} AS php-extension-installer

FROM docker.io/library/php:${PHP_VERSION}-fpm-alpine AS base

COPY --from=php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions \
        intl \
        mbstring \
        pdo_pgsql \
        sockets \
    && rm /usr/local/bin/install-php-extensions \
    && apk add --no-cache tini chromium

COPY --from=caddy /usr/bin/caddy /usr/local/bin/caddy

WORKDIR /app

COPY container/php/conf.d/app.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY container/php/php-fpm.d/zz-app.conf /usr/local/etc/php-fpm.d/zz-app.conf
COPY container/caddy/Caddyfile /etc/caddy/Caddyfile
COPY --chmod=755 container/entrypoint.sh /usr/local/bin/entrypoint

ENV XDG_CONFIG_HOME=/tmp/caddy/config \
    XDG_DATA_HOME=/tmp/caddy/data \
    SERVER_NAME=:8080

EXPOSE 8080
STOPSIGNAL SIGTERM
ENTRYPOINT ["/sbin/tini", "--", "entrypoint"]

FROM base AS dev

ARG XDEBUG_VERSION
RUN apk add --no-cache --virtual .xdebug-build-deps $PHPIZE_DEPS linux-headers \
    && mkdir /tmp/xdebug \
    && wget -qO- https://codeload.github.com/xdebug/xdebug/tar.gz/${XDEBUG_VERSION} | tar -xz -C /tmp/xdebug --strip-components=1 \
    && cd /tmp/xdebug \
    && phpize \
    && ./configure \
    && make -j"$(nproc)" \
    && make install \
    && docker-php-ext-enable xdebug \
    && cd / \
    && rm -rf /tmp/xdebug \
    && apk del .xdebug-build-deps

COPY --from=composer /usr/bin/composer /usr/local/bin/composer

RUN cp /usr/local/etc/php/php.ini-development /usr/local/etc/php/php.ini
COPY container/php/conf.d/app.dev.ini /usr/local/etc/php/conf.d/zz-app.dev.ini
COPY container/php/php-fpm.d/zz-app.dev.conf /usr/local/etc/php-fpm.d/zz-app.dev.conf

ENV APP_ENV=dev \
    COMPOSER_ALLOW_SUPERUSER=1 \
    PHP_FPM_ARGS=--allow-to-run-as-root \
    XDEBUG_MODE=debug

FROM base AS vendor

COPY --from=composer /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1 \
    APP_ENV=prod

COPY . .
RUN rm -rf container
RUN php -r 'exit(json_decode(file_get_contents("vendor/composer/installed.json"))->dev === false ? 0 : 1);' \
    || { echo 'vendor is missing or contains dev packages, run "composer install --no-dev" first' >&2; exit 1; }
RUN grep -q '"viteServer": null' public/build/.vite/entrypoints.json \
    || { echo 'public/build is missing or comes from the Vite dev server, run "yarn build" first' >&2; exit 1; }
RUN composer dump-autoload --no-dev --classmap-authoritative \
    && composer run-script --no-dev post-install-cmd \
    && chmod +x bin/console

FROM base AS prod

ENV APP_ENV=prod \
    APP_DEBUG=0

RUN cp /usr/local/etc/php/php.ini-production /usr/local/etc/php/php.ini
COPY container/php/conf.d/app.prod.ini /usr/local/etc/php/conf.d/zz-app.prod.ini

COPY --from=vendor --chown=www-data:www-data /app /app

ARG APP_VERSION=dev
ARG APP_COMMIT=
ARG APP_BUILD_DATE=
ENV APP_VERSION=${APP_VERSION} \
    APP_COMMIT=${APP_COMMIT} \
    APP_BUILD_DATE=${APP_BUILD_DATE}

USER www-data
