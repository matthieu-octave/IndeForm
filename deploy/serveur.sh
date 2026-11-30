#!/usr/bin/env bash
# Déploiement sur le serveur PlanetHoster N0C, lancé par GitHub Actions (.github/workflows/deploiement.yml).
# Le script n'a pas besoin d'être présent sur le serveur : le workflow l'envoie par SSH (bash -s).
#
# Usage : bash serveur.sh <commit> <appli> [<appli>...]
#   appli : form-pilot, compte, form-studio, sites, ou « test » (vérifie seulement la connexion et les outils).
#
# Lancement à la main depuis le serveur (même effet que le workflow) :
#   curl -fsSL https://raw.githubusercontent.com/matthieu-octave/IndeForm/main/deploy/serveur.sh | bash -s -- main form-pilot
set -euo pipefail
export PATH="$HOME/bin:$PATH"

REPO="matthieu-octave/IndeForm"
COMMIT="${1:?commit manquant}"
shift
[ "$#" -gt 0 ] || { echo "Aucune appli à déployer." >&2; exit 1; }

PILOT_APP="$HOME/apps/formpilot-dev"
PILOT_PUBLIC="$HOME/indeform/form-pilot"
COMPTE_SRC="$HOME/apps/compte-src/compte"
STUDIO_SRC="$HOME/apps/form-studio-src/form-studio"
WORK="$HOME/indeform-deploiement"
# Landings : https://mowd.fr/indeform/ et https://mowd.fr/indeform/formpilot/
SITES_DIR="${SITES_DIR:-$HOME/public_html/indeform}"

etape() { printf '\n==> %s\n' "$*"; }

# Code du commit déployé, téléchargé une seule fois (le dépôt est public).
source_du_commit() {
    if [ ! -d "$WORK/src" ]; then
        rm -rf "$WORK" && mkdir -p "$WORK/src"
        curl -fsSL "https://codeload.github.com/$REPO/tar.gz/$COMMIT" -o "$WORK/src.tar.gz"
        tar -xzf "$WORK/src.tar.gz" -C "$WORK/src" --strip-components=1
    fi
}

deployer_test() {
    etape "Test de connexion"
    echo "Utilisateur : $(whoami) sur $(hostname)"
    php -v | head -n 1
    composer --version 2>/dev/null | head -n 1 || echo "composer introuvable dans ~/bin"
    for d in "$PILOT_APP" "$PILOT_PUBLIC" "$COMPTE_SRC" "$STUDIO_SRC" "$SITES_DIR"; do
        [ -d "$d" ] && echo "OK      $d" || echo "ABSENT  $d"
    done
}

deployer_form_pilot() {
    etape "Form'Pilot : sauvegarde de la base"
    (cd "$PILOT_APP" && php artisan formpilot:sauvegarder)

    etape "Form'Pilot : copie du code actuel (retour arrière)"
    mkdir -p "$HOME/backups/formpilot-code" && chmod 700 "$HOME/backups/formpilot-code"
    local archive="$HOME/backups/formpilot-code/formpilot-code-$(date +%Y-%m-%d_%H%M%S).tar.gz"
    tar -czf "$archive" -C "$(dirname "$PILOT_APP")" --exclude=vendor --exclude=storage --exclude='database/database.sqlite*' "$(basename "$PILOT_APP")"
    chmod 600 "$archive"
    echo "$archive"
    # On garde les 10 dernières copies.
    ls -1t "$HOME"/backups/formpilot-code/formpilot-code-*.tar.gz | tail -n +11 | xargs -r rm -f

    source_du_commit
    local ancien_lock="" nouveau_lock
    [ -f "$PILOT_APP/composer.lock" ] && ancien_lock=$(md5sum < "$PILOT_APP/composer.lock")
    nouveau_lock=$(md5sum < "$WORK/src/form-pilot/composer.lock")

    etape "Form'Pilot : mise à jour du code"
    rsync -a --exclude .env --exclude 'database/database.sqlite*' --exclude storage/ --exclude vendor/ \
        "$WORK/src/form-pilot/" "$PILOT_APP/"

    cd "$PILOT_APP"
    if [ "$ancien_lock" != "$nouveau_lock" ] || [ ! -d vendor ]; then
        etape "Form'Pilot : dépendances (composer.lock a changé)"
        composer install --no-dev --optimize-autoloader --no-interaction
    fi

    etape "Form'Pilot : migrations et caches"
    php artisan migrate --force
    php artisan optimize:clear
    php artisan optimize
    cp public/css/app.css "$PILOT_PUBLIC/css/app.css"
    echo "Form'Pilot est à jour : $COMMIT"
}

deployer_compte() {
    etape "Compte : sauvegarde de la base"
    bash "$COMPTE_SRC/backup.sh"
    etape "Compte : mise à jour"
    bash "$COMPTE_SRC/deploy.sh"
}

deployer_form_studio() {
    etape "Form'Studio : sauvegarde de la base"
    bash "$STUDIO_SRC/backup.sh"
    etape "Form'Studio : mise à jour"
    bash "$STUDIO_SRC/deploy.sh"
}

deployer_sites() {
    [ -d "$SITES_DIR" ] || { echo "Dossier des landings introuvable : $SITES_DIR" >&2; exit 1; }
    source_du_commit
    etape "Landings : mise à jour"
    # Sans --delete : le dossier formpilot/ et tout fichier ajouté à la main sur le serveur sont conservés.
    rsync -a "$WORK/src/sites/indeform/" "$SITES_DIR/"
    mkdir -p "$SITES_DIR/formpilot"
    rsync -a "$WORK/src/sites/formpilot/" "$SITES_DIR/formpilot/"
    echo "Landings à jour dans $SITES_DIR"
}

for appli in "$@"; do
    case "$appli" in
        test) deployer_test ;;
        form-pilot) deployer_form_pilot ;;
        compte) deployer_compte ;;
        form-studio) deployer_form_studio ;;
        sites) deployer_sites ;;
        *) echo "Appli inconnue : $appli" >&2; exit 1 ;;
    esac
done

rm -rf "$WORK"
etape "Terminé"
