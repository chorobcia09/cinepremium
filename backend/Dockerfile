# CinePremium API – obraz dla Render (i dowolnego hostingu kontenerów). NFR-KOM-04: konfiguracja ze zmiennych środowiskowych.
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-interaction --prefer-dist --optimize-autoloader --ignore-platform-reqs

FROM php:8.4-apache
RUN apt-get update && apt-get install -y --no-install-recommends libpq-dev libzip-dev libpng-dev libjpeg-dev libfreetype6-dev unzip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo_pgsql pgsql zip pcntl bcmath gd \
    && a2enmod rewrite headers remoteip \
    && rm -rf /var/lib/apt/lists/*

# PHP: domyślne 128 MB i 30 s nie wystarczają do wygenerowania dokumentacji OpenAPI na wolnej instancji
RUN printf 'memory_limit=256M\nmax_execution_time=120\nexpose_php=0\n' > /usr/local/etc/php/conf.d/cinepremium.ini

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri "s!/var/www/html!${APACHE_DOCUMENT_ROOT}!g" /etc/apache2/sites-available/*.conf /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
    && sed -ri 's!^(\s*CustomLog)\s+\S+!\1 /proc/self/fd/1!; s!^(\s*ErrorLog)\s+\S+!\1 /proc/self/fd/2!' /etc/apache2/sites-available/*.conf /etc/apache2/apache2.conf \
    && printf 'ServerName localhost\nRemoteIPHeader X-Forwarded-For\nRemoteIPInternalProxy 10.0.0.0/8 172.16.0.0/12 192.168.0.0/16\n' > /etc/apache2/conf-available/cinepremium.conf \
    && a2enconf cinepremium

WORKDIR /var/www/html
COPY . .
COPY --from=vendor /app/vendor ./vendor
RUN mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod +x docker/start.sh

EXPOSE 10000
CMD ["docker/start.sh"]
