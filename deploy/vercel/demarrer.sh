#!/bin/sh
# Démarrage d'un conteneur Vercel (Compte, Form'Pilot ou Form'Studio). La configuration vient des
# variables d'environnement du projet Vercel, d'où les caches construits ici et non dans l'image.
set -e
cd "/app/$APP_DIR"
mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
php artisan config:cache
php artisan route:cache
php artisan view:cache
# Migrations au démarrage seulement si on le demande (MIGRER_AU_DEMARRAGE=1) : plusieurs instances
# peuvent démarrer en même temps.
if [ "${MIGRER_AU_DEMARRAGE:-0}" = "1" ]; then
    php artisan migrate --force
fi
exec frankenphp php-server --listen ":${PORT:-8080}" --root public/
