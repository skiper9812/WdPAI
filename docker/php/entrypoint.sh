#!/bin/sh
set -eu

ENV_INI="/usr/local/etc/php/conf.d/zz-app-env.ini"

if [ -w /usr/local/etc/php/conf.d ]; then
    if [ "${APP_ENV:-production}" = "development" ]; then
        printf 'display_errors = On\ndisplay_startup_errors = On\n' > "$ENV_INI"
    else
        printf 'display_errors = Off\ndisplay_startup_errors = Off\n' > "$ENV_INI"
    fi
fi

exec docker-php-entrypoint "$@"
