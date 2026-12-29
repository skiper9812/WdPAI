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

UPLOADS_DIR="/app/public/uploads"
if [ "$(id -u)" -eq 0 ] && [ ! -L "$UPLOADS_DIR" ] && mountpoint -q "$UPLOADS_DIR" 2>/dev/null && [ -w "$UPLOADS_DIR" ]; then
    mkdir -p "$UPLOADS_DIR/rooms" "$UPLOADS_DIR/reports"
    chown -R www-data:www-data "$UPLOADS_DIR"
    chmod 0755 "$UPLOADS_DIR" "$UPLOADS_DIR/rooms" "$UPLOADS_DIR/reports"
fi

exec docker-php-entrypoint "$@"
