FROM karimabdelaah/php8.3-fullstack:fpm

WORKDIR /var/www
COPY core/. /var/www/
RUN mkdir -p storage/app/public storage/app/private storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache

############################# scripts #############################
COPY scripts/entrypoint.sh /tmp/entrypoint.sh
COPY scripts/prepare_env.sh /bin/prepare_env.sh
COPY scripts/fix_permissions.sh /bin/fix_permissions.sh
RUN chmod +x /tmp/entrypoint.sh /bin/prepare_env.sh /bin/fix_permissions.sh \
    && chmod 777 -R /tmp && chmod o+t -R /tmp

############################# app #############################
RUN composer install --no-ansi --no-interaction --no-plugins --optimize-autoloader \
    && chown -R www-data:www-data /var/www

############################# php + supervisor #############################
COPY .docker/supervisor/app.conf /etc/supervisord.conf
COPY .docker/php/php.ini /usr/local/etc/php/conf.d/app.ini

ENTRYPOINT ["/tmp/entrypoint.sh"]
