#!/bin/sh
# First run, inside the app container: docker exec -it manasa-app /bin/prepare_env.sh
echo "in prepare_env.sh"
cd /var/www
wait_for_db() {
  i=0
  until php -r 'try { new PDO("mysql:host=".getenv("DB_HOST").";port=".(getenv("DB_PORT")?:3306), getenv("DB_USERNAME"), getenv("DB_PASSWORD")); exit(0);} catch (Throwable $e) { exit(1);} ' 2>/dev/null \
     || php artisan db:show >/dev/null 2>&1; do
    i=$((i+1)); [ $i -ge 60 ] && { echo "database not reachable after 120s"; return 1; }
    echo "waiting for the database..."; sleep 2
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
php artisan storage:link
wait_for_db && php artisan migrate --force
php artisan db:seed --force
/bin/fix_permissions.sh
