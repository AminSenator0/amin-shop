
# ---------- مرحله ۱: بیلد فرانت‌اند ----------
FROM node:20-alpine AS frontend

WORKDIR /app

COPY package.json package-lock.json ./

RUN npm ci --no-audit --no-fund

COPY resources ./resources
COPY vite.config.js ./
COPY tailwind.config.js postcss.config.js ./

RUN npm run build

# ---------- مرحله ۲: ایمیج نهایی ----------
FROM php:8.4-fpm

RUN apt-get update && apt-get install -y \
        libpng-dev \
        libjpeg-dev \
        libfreetype6-dev \
        libwebp-dev \
        libzip-dev \
        libonig-dev \
        libxml2-dev \
        libicu-dev \
        unzip \
        zip \
        curl \
        git \
        nginx \
        supervisor \
    && docker-php-ext-configure gd \
        --with-freetype \
        --with-jpeg \
        --with-webp \
    && docker-php-ext-install -j$(nproc) \
        gd \
        calendar \
        pdo \
        pdo_mysql \
        mbstring \
        exif \
        pcntl \
        bcmath \
        zip \
        intl \
        opcache \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*


# ---------- Composer ----------
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN usermod -u 1000 www-data \
    && groupmod -g 1000 www-data


# ---------- Laravel ----------
WORKDIR /var/www/html

COPY composer.json composer.lock ./

RUN composer install \
    --no-scripts \
    --no-autoloader \
    --no-dev \
    --prefer-dist \
    --no-interaction


COPY . .


# ---------- فرانت‌اند Build شده ----------
COPY --from=frontend /app/public/build ./public/build


# ---------- تنظیمات سرویس‌ها ----------
COPY docker/php-fpm/www.conf /usr/local/etc/php-fpm.d/zz-shop.conf
COPY docker/php/opcache.ini /usr/local/etc/php/conf.d/zz-opcache.ini
COPY docker/supervisor/supervisord.conf /etc/supervisor/conf.d/supervisord.conf

COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh

RUN chmod +x /usr/local/bin/entrypoint.sh


# حذف Nginx پیش‌فرض Debian
RUN rm -f /etc/nginx/sites-enabled/default

# تنظیم Nginx فروشگاه
COPY docker/nginx/00-realip.conf /etc/nginx/conf.d/00-realip.conf
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf

# ---------- دسترسی‌ها و Autoload ----------
RUN composer dump-autoload --optimize \
    && chown -R www-data:www-data /var/www/html \
    && chmod -R 775 storage bootstrap/cache \
    && mkdir -p /var/log/supervisor


EXPOSE 80

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]

CMD ["/usr/bin/supervisord", "-c", "/etc/supervisor/conf.d/supervisord.conf"]
