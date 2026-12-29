FROM php:8.3-fpm-alpine

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

RUN apk add --no-cache \
        zlib \
        libzip \
        libpng \
        libjpeg-turbo \
        postgresql-libs \
    && apk add --no-cache --virtual .build-deps \
        zlib-dev \
        libzip-dev \
        libpng-dev \
        libjpeg-turbo-dev \
        postgresql-dev \
        $PHPIZE_DEPS \
    && docker-php-ext-configure gd --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        opcache \
        zip \
        gd \
        bcmath \
        pgsql \
        pdo_pgsql \
    && apk del .build-deps

COPY docker/php/portal.ini /usr/local/etc/php/conf.d/portal.ini
COPY docker/php/entrypoint.sh /usr/local/bin/portal-entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/portal-entrypoint.sh \
    && chmod +x /usr/local/bin/portal-entrypoint.sh

COPY composer.json composer.lock ./
COPY bin ./bin
COPY database/migrations ./database/migrations
COPY lang ./lang
COPY public ./public
COPY src ./src

RUN mkdir -p /app/public/uploads/rooms /app/public/uploads/reports \
    && chown -R www-data:www-data /app/public/uploads \
    && chmod 0755 /app/public/uploads /app/public/uploads/rooms /app/public/uploads/reports

ENTRYPOINT ["/usr/local/bin/portal-entrypoint.sh"]
CMD ["php-fpm"]
