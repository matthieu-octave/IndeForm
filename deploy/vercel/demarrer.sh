#!/bin/sh
# Démarrage d'un conteneur Vercel (Compte, Form'Pilot ou Form'Studio). La configuration vient des
# variables d'environnement du projet Vercel, d'où les caches construits ici et non dans l'image.
set -e
cd "/app/$APP_DIR"

# Vercel partage les variables entre tous les services d'un projet. Une variable propre à un service
# porte son préfixe (COMPTE__, PILOT__ ou STUDIO__) : COMPTE__DB_USERNAME devient DB_USERNAME dans le
# conteneur du Compte et n'existe pas pour les deux autres. La version préfixée l'emporte sur la commune.
case "$APP_DIR" in
    compte) PREFIXE=COMPTE__ ;;
    form-pilot) PREFIXE=PILOT__ ;;
    form-studio) PREFIXE=STUDIO__ ;;
    *) PREFIXE= ;;
esac
if [ -n "$PREFIXE" ]; then
    for nom in $(env | sed -n "s/^\(${PREFIXE}[A-Za-z0-9_]*\)=.*/\1/p"); do
        eval "export ${nom#"$PREFIXE"}=\"\$$nom\""
    done
fi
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
