#!/usr/bin/env bash
# Mise à jour de Form'Studio sur le serveur (PlanetHoster N0C).
# Usage : bash ~/apps/form-studio-src/form-studio/deploy.sh
# Fonctionnement et retour arrière : deploy/bascule.sh.
set -euo pipefail
cd "$(dirname "$0")/.."
export PATH="$HOME/bin:$PATH"
RACINE=$PWD
PREPARATION="$RACINE/.preparation"

git fetch origin main
COMMIT=$(git rev-parse FETCH_HEAD)
rm -rf "$PREPARATION" && mkdir "$PREPARATION"
git archive "$COMMIT" form-studio shared deploy | tar -x -C "$PREPARATION"

source "$PREPARATION/deploy/bascule.sh"
basculer_depuis_git "$RACINE" form-studio "$COMMIT"

rm -rf "$PREPARATION"
echo "Form'Studio est à jour : $(git -C "$RACINE" log -1 --format='%h %s')"
