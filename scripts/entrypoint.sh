#!/bin/sh
cd /var/www
echo "in entrypoint.sh"

/bin/fix_permissions.sh
php artisan migrate --force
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
