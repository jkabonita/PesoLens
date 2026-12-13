FROM python:3.13-slim-bookworm AS ingestion
COPY services/ingestion/requirements.lock /tmp/requirements.lock
RUN python -m venv /opt/venv && /opt/venv/bin/pip install --no-cache-dir -r /tmp/requirements.lock

FROM php:8.4-fpm-bookworm
RUN apt-get update && apt-get install -y --no-install-recommends \
    nginx supervisor python3 python3-venv libpq-dev libsqlite3-dev libonig-dev libicu-dev libzip-dev unzip git \
    && docker-php-ext-install -j2 pdo_pgsql pdo_sqlite mbstring intl zip bcmath opcache \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY --from=ingestion /usr/local/ /usr/local/
COPY --from=ingestion /opt/venv /opt/venv
WORKDIR /app
COPY apps/laravel/composer.json apps/laravel/composer.lock /app/apps/laravel/
RUN cd apps/laravel && composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist
COPY . /app
RUN mkdir -p apps/laravel/storage/app/private apps/laravel/storage/framework/cache/data \
    apps/laravel/storage/framework/sessions apps/laravel/storage/framework/views apps/laravel/storage/logs apps/laravel/bootstrap/cache \
    && cd apps/laravel && composer dump-autoload --no-dev --optimize --no-interaction \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod +x /app/deploy/start.sh
COPY deploy/nginx.conf.template /etc/nginx/pesolens.template
COPY deploy/supervisord.conf /etc/supervisor/conf.d/pesolens.conf
RUN printf '[www]\nclear_env = no\npm = ondemand\npm.max_children = 4\npm.process_idle_timeout = 10s\n' > /usr/local/etc/php-fpm.d/zz-pesolens.conf \
    && printf 'expose_php=Off\nmemory_limit=128M\nopcache.enable=1\nopcache.validate_timestamps=0\n' > /usr/local/etc/php/conf.d/pesolens.ini
ENV PORT=10000 SAHOD_PYTHON=/opt/venv/bin/python PYTHONUTF8=1 APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr
EXPOSE 10000
CMD ["/app/deploy/start.sh"]
