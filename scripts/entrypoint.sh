#!/bin/sh
cd /var/www
wait_for_db() {
  i=0
  until php -r 'try { new PDO("mysql:host=".getenv("DB_HOST").";port=".(getenv("DB_PORT")?:3306), getenv("DB_USERNAME"), getenv("DB_PASSWORD")); exit(0);} catch (Throwable $e) { exit(1);} ' 2>/dev/null \
     || php artisan db:show >/dev/null 2>&1; do
    i=$((i+1)); [ $i -ge 60 ] && { echo "database not reachable after 120s"; return 1; }
    echo "waiting for the database..."; sleep 2
  done
}
echo "in entrypoint.sh"

/bin/fix_permissions.sh
wait_for_db && php artisan migrate --force
# cache only in production (a cached config makes local tests ignore phpunit.xml)
if grep -q '^APP_ENV=production' .env 2>/dev/null; then
  php artisan config:cache
  php artisan route:cache
  php artisan view:cache
else
  php artisan optimize:clear
fi

/usr/bin/supervisord -c /etc/supervisord.conf &
exec php-fpm
