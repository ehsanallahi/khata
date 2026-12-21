# Production image for platforms that run containers (Render, see
# docs/DEPLOY-RENDER-FREE.md). Apache + mod_php serves public/; the entrypoint
# caches config and runs migrations before Apache starts.

# ── front-end assets ─────────────────────────────────────────────────────
FROM node:24-bookworm-slim AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
# Type checking runs in CI; the image only needs the bundle.
RUN npx vite build

# ── application ──────────────────────────────────────────────────────────
FROM php:8.3-apache-bookworm

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql pgsql bcmath intl zip gd opcache
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

# Apache listens on $PORT (Render sets it; 10000 otherwise).
RUN a2enmod rewrite headers \
 && rm -f /etc/apache2/sites-enabled/000-default.conf \
 && sed -i 's/^Listen 80$/Listen ${PORT}/' /etc/apache2/ports.conf
COPY docker/apache.conf /etc/apache2/sites-enabled/khata.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/khata.ini

WORKDIR /var/www/khata
COPY composer.json composer.lock ./
COPY packages ./packages
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress
COPY . .
COPY --from=assets /app/public/build ./public/build
RUN composer dump-autoload --optimize --no-dev --no-interaction \
 && chown -R www-data:www-data storage bootstrap/cache

COPY docker/entrypoint.sh /usr/local/bin/khata-entrypoint
RUN chmod +x /usr/local/bin/khata-entrypoint

ENV APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr PORT=10000
EXPOSE 10000
CMD ["khata-entrypoint"]
