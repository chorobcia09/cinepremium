#!/bin/sh
# Start kontenera: migracje, cache konfiguracji, proces kolejki i harmonogram w tle, Apache na porcie $PORT (Render: 10000).
set -e
cd /var/www/html

PORT="${PORT:-10000}"
sed -ri "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

if [ -z "$APP_KEY" ]; then echo "Brak APP_KEY (wygeneruj: php artisan key:generate --show)"; exit 1; fi

# Częsty błąd: klucz wklejony bez prefiksu "base64:" (44 znaki kończące się "="). Laravel traktuje go wtedy jak surowy
# napis o złej długości i zgłasza "Unsupported cipher or incorrect key length" (500 na trasach z ciasteczkami, np. /docs/api).
case "$APP_KEY" in
  base64:*) ;;
  *=) if [ "${#APP_KEY}" -eq 44 ]; then export APP_KEY="base64:$APP_KEY"; echo "APP_KEY: dopisano brakujący prefiks base64:"; fi ;;
esac
case "$APP_KEY" in
  base64:*) ;;
  *) if [ "${#APP_KEY}" -ne 32 ]; then echo "APP_KEY ma zły format. Wygeneruj poprawny: php artisan key:generate --show (wynik zaczyna się od base64:)"; exit 1; fi ;;
esac

php artisan config:cache
php artisan route:cache
php artisan migrate --force      # tylko dopisuje brakujące migracje, nie kasuje danych

# NFR-ROZ-02: kolejka (PDF, maile, zwroty) i harmonogram (wygaszanie zamówień, bilety, anonimizacja) w tym samym kontenerze
if [ "${RUN_WORKERS:-true}" = "true" ]; then
  (while true; do php artisan queue:work --sleep=3 --tries=3 --max-time=3600 || true; sleep 2; done) &
  (while true; do php artisan schedule:run >/dev/null 2>&1; sleep 60; done) &
fi

# Dokumentacja OpenAPI (/docs/api): generowanie trwa kilkanaście sekund, więc buforujemy ją w tle zaraz po starcie
# (po buforowaniu odpowiedź to ok. 0,5 s). Pliki przekazujemy użytkownikowi Apache.
(php artisan scramble:cache >/dev/null 2>&1; chown -R www-data:www-data storage bootstrap/cache) &

chown -R www-data:www-data storage bootstrap/cache
exec apache2-foreground
