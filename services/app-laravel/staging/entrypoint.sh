#!/bin/sh
set -eu
fail() { echo 'Invalid staging environment or secret format.' >&2; exit 1; }
[ "$APP_ENV" = staging ] && [ "$APP_DEBUG" = false ] || fail
case "$ALERT_DEMO_ENABLED" in true|false) ;; *) fail ;; esac
read_hex() {
    value=$(cat "/run/secrets/$1") || exit 1
    case "$value" in *[!0-9a-f]*) fail ;; esac
    [ "${#value}" = 64 ] || fail
    printf %s "$value"
}
APP_KEY=$(cat /run/secrets/app_key)
printf '%s\n' "$APP_KEY" | grep -Eq '^base64:[A-Za-z0-9+/]{43}=$' || fail
[ "${#APP_KEY}" = 51 ] || fail
REDIS_PASSWORD=$(read_hex redis_password)
case "$DB_USERNAME" in
    ocr_runtime) DB_PASSWORD=$(read_hex db_password) ;;
    ocr_migrator)
        [ "$1" = php ] && [ "$2" = artisan ] || fail
        DB_PASSWORD=$(read_hex migration_password) ;;
    *) fail ;;
esac
export APP_KEY REDIS_PASSWORD DB_PASSWORD
if [ "$1" = php-fpm ]; then
    exec "$@"
fi
exec su-exec www-data "$@"
