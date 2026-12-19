#!/bin/sh
# First run, inside the app container: docker exec -it ratel-app /bin/prepare_env.sh
echo "in prepare_env.sh"
cd /var/www
wait_for_db() {
  i=0
  until php -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); try { Illuminate\Support\Facades\DB::connection()->getPdo(); exit(0); } catch (Throwable $e) { fwrite(STDERR, $e->getMessage()."\n"); exit(1); }' 2>/tmp/db-wait.err; do
    i=$((i+1))
    if [ $i -ge 60 ]; then echo "database not reachable after 120s:"; cat /tmp/db-wait.err; return 1; fi
    echo "waiting for the database... ($(head -c 160 /tmp/db-wait.err))"; sleep 2
  done
}

composer install --no-interaction --prefer-dist --optimize-autoloader

if [ -f .env ]; then
  echo ".env exists."
else
  cp .env.example .env
  echo ".env created from .env.example — set SUPER_ADMIN_PHONE / SUPER_ADMIN_PASSWORD and DB_* (same as the root .env)."
fi

grep -q '^APP_KEY=base64' .env || php artisan key:generate
grep -q '^JWT_SECRET=.\+' .env || php artisan jwt:secret --force
php artisan storage:link 2>/dev/null || true
wait_for_db && php artisan migrate --force
php artisan db:seed --force
/bin/fix_permissions.sh
