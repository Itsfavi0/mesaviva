# MesaViva para el despliegue (T22). Dos imágenes salen de este archivo:
#   - `app`: PHP-FPM con el código y las dependencias de producción;
#   - `web`: Nginx con los archivos públicos (CSS, JS compilado, fotos) que reenvía lo demás a PHP-FPM.
# No se usa para desarrollar: ahí se trabaja con `php artisan serve` y `npm run dev` (ver el README).

# ---------- 1. Front-end compilado (Vite) ----------
FROM node:24-alpine AS assets
WORKDIR /build
COPY package.json package-lock.json ./
RUN npm ci
# Tailwind busca sus clases en las vistas y en el JS, así que hacen falta junto a la configuración.
COPY vite.config.js tailwind.config.js postcss.config.js ./
COPY resources ./resources
COPY public ./public
RUN npm run build

# ---------- 2. Dependencias de PHP (solo producción) ----------
FROM composer:2 AS vendor
WORKDIR /build
COPY composer.json composer.lock ./
# `--no-scripts`: los comandos de Laravel necesitan el código, que todavía no está copiado.
# Se ignoran los requisitos de plataforma: esta imagen es solo para descargar paquetes; la imagen final (PHP 8.4) tiene las extensiones.
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs

# ---------- 3. La aplicación: PHP-FPM ----------
FROM php:8.4-fpm-alpine AS app
COPY --from=ghcr.io/mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_mysql opcache
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
COPY --from=vendor /build/vendor ./vendor
COPY . .
COPY --from=assets /build/public/build ./public/build
COPY docker/php.ini /usr/local/etc/php/conf.d/mesaviva.ini
COPY docker/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint \
    && composer dump-autoload --no-dev --optimize --classmap-authoritative --no-scripts \
    && php artisan package:discover --ansi \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache public/images/menu

ENTRYPOINT ["entrypoint"]
CMD ["php-fpm"]

# ---------- 4. Nginx con los archivos públicos ----------
FROM nginx:1.27-alpine AS web
COPY docker/nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=app /var/www/html/public /var/www/html/public
