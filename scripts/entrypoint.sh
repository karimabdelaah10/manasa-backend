#!/bin/sh
cd /var/www
wait_for_db() {
  i=0
  until php -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); try { Illuminate\Support\Facades\DB::connection()->getPdo(); exit(0); } catch (Throwable $e) { fwrite(STDERR, $e->getMessage()."\n"); exit(1); }' 2>/tmp/db-wait.err; do
    i=$((i+1))
    if [ $i -ge 60 ]; then echo "database not reachable after 120s:"; cat /tmp/db-wait.err; return 1; fi
    echo "waiting for the database... ($(head -c 160 /tmp/db-wait.err))"; sleep 2
  done
}
echo "in entrypoint.sh"

# a fresh checkout has no vendor/ (the ./core mount hides the image's copy)
if [ ! -f vendor/autoload.php ]; then
  echo "vendor/ missing: composer install"
  if grep -q '^APP_ENV=production' .env 2>/dev/null; then
    composer install --no-interaction --prefer-dist --optimize-autoloader --no-dev
  else
    composer install --no-interaction --prefer-dist --optimize-autoloader
  fi
fi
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
