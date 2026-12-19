#!/bin/sh
# First run, inside the app container: docker exec -it manasa-app /bin/prepare_env.sh
echo "in prepare_env.sh"
cd /var/www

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
php artisan migrate --force
php artisan db:seed --force
/bin/fix_permissions.sh
