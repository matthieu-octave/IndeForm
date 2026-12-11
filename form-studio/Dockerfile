# Image Vercel de Form’Studio (service « form-studio » de vercel.json). PlanetHoster ne l'utilise pas.
# Contexte de construction : la racine du dépôt, pour atteindre shared/ (dépôts Composer « path »).
# Construire en local : docker build -f form-studio/Dockerfile -t form-studio .

FROM node:22-alpine AS assets
WORKDIR /app/form-studio
COPY form-studio/package.json ./
RUN npm install --no-audit --no-fund
COPY form-studio/ ./
RUN npm run build

FROM dunglas/frankenphp:1-php8.3
RUN install-php-extensions pdo_mysql pdo_pgsql pdo_sqlite intl zip bcmath opcache
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr TRUSTED_PROXIES=* \
    COMPOSER_ALLOW_SUPERUSER=1 APP_DIR=form-studio
WORKDIR /app/form-studio
COPY shared/ /app/shared/
COPY form-studio/composer.json form-studio/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY form-studio/ ./
COPY --from=assets /app/form-studio/public/build ./public/build
RUN composer dump-autoload --optimize --no-dev --no-interaction \
 && chown -R www-data:www-data storage bootstrap/cache
COPY deploy/vercel/demarrer.sh /usr/local/bin/demarrer
CMD ["sh", "/usr/local/bin/demarrer"]
