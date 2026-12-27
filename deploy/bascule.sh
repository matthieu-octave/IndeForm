# Fonctions communes de mise à jour, chargées par deploy/serveur.sh et par <appli>/deploy.sh (source).
#
# Installer les dépendances peut prendre plus d'une minute sur l'hébergement. Elles sont donc préparées
# à côté, pendant que l'ancienne version continue de répondre. Le code et les dépendances basculent
# ensuite ensemble, derrière une page de maintenance de quelques secondes. En cas d'échec, l'ancienne
# version est remise en service.
#
# Avant d'appeler « basculer », définir :
#   placer_code     copie le nouveau code dans l'appli
#   retablir_code   remet l'ancien code
#   mettre_en_cache reconstruit les caches de Laravel

BASCULE_APPLI=""
BASCULE_MAINTENANCE=0   # 1 : page de maintenance posée ici, à lever à la fin

# basculer <copie du nouveau code de l'appli> <dossier de l'appli en service>
basculer() {
    local source="$1" appli="$2" dependances=0
    BASCULE_APPLI="$appli"
    [ ! -e "$appli/.vendor-ancien" ] || { echo "$appli/.vendor-ancien existe : une mise à jour précédente a été interrompue, à vérifier à la main." >&2; return 1; }

    # Empreinte de ce qui a servi à construire vendor/, gardée dedans : un « git pull » fait à la main ne trompe
    # pas ce test. composer.json compte aussi : sa section « autoload » peut changer sans composer.lock.
    local empreinte
    empreinte=$(cat "$source/composer.json" "$source/composer.lock" | md5sum)
    [ "$(cat "$appli/vendor/.empreinte" 2>/dev/null)" = "$empreinte" ] || dependances=1

    if [ "$dependances" = 1 ]; then
        echo "Préparation des dépendances (l'appli reste en service)"
        rm -rf "$source/vendor"
        [ ! -d "$appli/vendor" ] || cp -a "$appli/vendor" "$source/vendor"
        (cd "$source" && composer install --no-dev --optimize-autoloader --no-interaction --no-scripts)
        echo "$empreinte" > "$source/vendor/.empreinte"
    fi

    trap bascule_echec EXIT
    if [ "$dependances" = 1 ] || ! diff -rq "$source/database/migrations" "$appli/database/migrations" >/dev/null 2>&1; then
        BASCULE_MAINTENANCE=1
        # Sans vendor (première installation), il n'y a rien à mettre en maintenance.
        # Si l'appli est déjà cassée, « down » échoue : la mise à jour continue, puisqu'elle peut la réparer.
        # Une maintenance mise à la main avant le déploiement est conservée.
        if [ -e "$appli/storage/framework/down" ]; then
            BASCULE_MAINTENANCE=0
        elif [ -d "$appli/vendor" ]; then
            (cd "$appli" && php artisan down --render=errors::503 --retry=10 --refresh=10) || echo "Page de maintenance indisponible, mise à jour poursuivie." >&2
        fi
    else
        BASCULE_MAINTENANCE=0
    fi

    placer_code
    if [ "$dependances" = 1 ]; then
        [ ! -d "$appli/vendor" ] || mv "$appli/vendor" "$appli/.vendor-ancien"
        mv "$source/vendor" "$appli/vendor"
    fi

    local bascule_a=$SECONDS

    cd "$appli"
    composer run-script --no-dev --no-interaction post-autoload-dump
    php artisan migrate --force
    mettre_en_cache
    if [ "$BASCULE_MAINTENANCE" = 1 ]; then
        attendre_opcache "$bascule_a"
        php artisan up
    fi

    BASCULE_MAINTENANCE=0
    trap - EXIT
    rm -rf "$appli/.vendor-ancien"
}

# OPcache ne revérifie les fichiers PHP que toutes les opcache.revalidate_freq secondes (2 par défaut) :
# rouvrir plus tôt ferait servir un mélange d'anciens et de nouveaux fichiers.
attendre_opcache() {
    local delai reste
    delai=$(php -r 'echo min(15, (int) (ini_get("opcache.revalidate_freq") ?: 2));' 2>/dev/null) || delai=2
    [[ "$delai" =~ ^[0-9]+$ ]] || delai=2
    reste=$((delai + 2 - (SECONDS - $1)))
    [ "$reste" -le 0 ] || sleep "$reste"
}

# Appelée à la sortie du script si la bascule n'est pas allée au bout.
bascule_echec() {
    local code=$?
    trap - EXIT
    set +e
    echo "ÉCHEC de la mise à jour : retour à la version précédente." >&2
    echo "Les migrations déjà passées ne sont pas annulées (sauvegarde faite avant la mise à jour)." >&2
    retablir_code
    if [ -d "$BASCULE_APPLI/.vendor-ancien" ]; then
        rm -rf "$BASCULE_APPLI/vendor"
        mv "$BASCULE_APPLI/.vendor-ancien" "$BASCULE_APPLI/vendor"
    fi
    cd "$BASCULE_APPLI" || exit 1
    rm -f bootstrap/cache/{config,packages,services}.php bootstrap/cache/routes-*.php
    php artisan package:discover
    mettre_en_cache
    if [ "$BASCULE_MAINTENANCE" = 1 ]; then
        attendre_opcache "$SECONDS"
        php artisan up
    fi
    [ "$code" -ne 0 ] || code=1
    exit "$code"
}

# basculer_depuis_git <racine du clone> <dossier de l'appli> <commit>
# Pour Compte et Form'Studio, servis directement depuis un clone du dépôt.
basculer_depuis_git() {
    BASCULE_RACINE="$1"
    BASCULE_NOUVEAU="$3"
    BASCULE_ANCIEN=$(git -C "$BASCULE_RACINE" rev-parse HEAD)
    placer_code() { git -C "$BASCULE_RACINE" merge --ff-only "$BASCULE_NOUVEAU"; }
    retablir_code() { git -C "$BASCULE_RACINE" reset --keep "$BASCULE_ANCIEN"; }
    mettre_en_cache() { php artisan config:cache && php artisan route:cache && php artisan view:cache; }
    basculer "$BASCULE_RACINE/.preparation/$2" "$BASCULE_RACINE/$2"
}
