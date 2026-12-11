# Image Vercel de Compte Indé’Form (service « compte » de vercel.json). PlanetHoster ne l'utilise pas.
# Contexte de construction : la racine du dépôt, pour atteindre shared/ (dépôts Composer « path »).
# Construire en local : docker build -f compte/Dockerfile -t compte .

FROM node:22-alpine AS assets
WORKDIR /app/compte
COPY compte/package.json ./
RUN npm install --no-audit --no-fund
COPY compte/ ./
RUN npm run build

FROM dunglas/frankenphp:1-php8.3
RUN install-php-extensions pdo_mysql pdo_pgsql pdo_sqlite intl zip bcmath opcache
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr TRUSTED_PROXIES=* \
    COMPOSER_ALLOW_SUPERUSER=1 APP_DIR=compte
WORKDIR /app/compte
COPY shared/ /app/shared/
COPY compte/composer.json compte/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY compte/ ./
COPY --from=assets /app/compte/public/build ./public/build
RUN composer dump-autoload --optimize --no-dev --no-interaction \
 && chown -R www-data:www-data storage bootstrap/cache
COPY deploy/vercel/demarrer.sh /usr/local/bin/demarrer
CMD ["sh", "/usr/local/bin/demarrer"]
