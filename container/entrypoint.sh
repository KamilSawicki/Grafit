#!/bin/sh
# Uruchamia PHP-FPM i Caddy w jednym kontenerze (PID 1 to tini).
# Gdy którykolwiek z procesów się zakończy, kontener kończy działanie,
# a silnik kontenerów może go zrestartować.
set -eu

fail() {
    echo "entrypoint: $1" >&2
    exit 1
}

if [ -n "${APP_SECRET_FILE:-}" ]; then
    [ -z "${APP_SECRET:-}" ] || fail "ustaw APP_SECRET albo APP_SECRET_FILE, nie obie zmienne"
    [ -r "$APP_SECRET_FILE" ] || fail "nie można odczytać pliku APP_SECRET_FILE ($APP_SECRET_FILE)"
    APP_SECRET=$(cat "$APP_SECRET_FILE")
    export APP_SECRET
fi

if [ "${APP_ENV:-}" = prod ]; then
    dev_secret=$(sed -n 's/^APP_SECRET=//p' .env.dev 2>/dev/null || true)
    [ -n "${APP_SECRET:-}" ] || fail "brak sekretu aplikacji: ustaw APP_SECRET albo APP_SECRET_FILE"
    [ "${#APP_SECRET}" -ge 32 ] || fail "sekret aplikacji musi mieć co najmniej 32 znaki"
    [ "$APP_SECRET" != "$dev_secret" ] || fail "sekret aplikacji jest wartością deweloperską z .env.dev"
fi

if [ "$#" -gt 0 ]; then
    exec "$@"
fi

attempt=1
until php bin/console dbal:run-sql --quiet 'SELECT 1' >/dev/null 2>&1; do
    if [ "$attempt" -ge 30 ]; then
        echo "entrypoint: baza danych niedostępna, przerywam" >&2
        exit 1
    fi
    echo "entrypoint: czekam na bazę danych ($attempt/30)" >&2
    attempt=$((attempt + 1))
    sleep 2
done

php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration --all-or-nothing
php bin/console league:oauth2-server:generate-keypair --skip-if-exists --quiet

# shellcheck disable=SC2086 # PHP_FPM_ARGS celowo dzielone na słowa
php-fpm ${PHP_FPM_ARGS:-} &
fpm_pid=$!

caddy run --config /etc/caddy/Caddyfile --adapter caddyfile &
caddy_pid=$!

stop_all() {
    # SIGQUIT: łagodne zamknięcie PHP-FPM, SIGTERM: łagodne zamknięcie Caddy
    kill -QUIT "$fpm_pid" 2>/dev/null || true
    kill -TERM "$caddy_pid" 2>/dev/null || true
    wait 2>/dev/null || true
}

trap 'stop_all; exit 0' TERM INT QUIT

# Busybox `wait -n` reaguje tylko na ostatnio uruchomione zadanie,
# dlatego sprawdzamy oba procesy w pętli. `sleep & wait` pozwala
# obsłużyć sygnał zatrzymania bez czekania na koniec `sleep`.
while kill -0 "$fpm_pid" 2>/dev/null && kill -0 "$caddy_pid" 2>/dev/null; do
    sleep 1 &
    wait $! || true
done

status=0
if ! kill -0 "$fpm_pid" 2>/dev/null; then
    wait "$fpm_pid" || status=$?
else
    wait "$caddy_pid" || status=$?
fi

echo "entrypoint: jeden z procesów zakończył działanie (kod $status), zatrzymuję kontener" >&2
stop_all
[ "$status" -eq 0 ] && status=1
exit "$status"
