#!/usr/bin/env bash
# Mise à jour du Compte Indé'Form sur le serveur (PlanetHoster N0C).
# Usage : bash ~/apps/compte-src/compte/deploy.sh
# Fonctionnement et retour arrière : deploy/bascule.sh.
set -euo pipefail
cd "$(dirname "$0")/.."
export PATH="$HOME/bin:$PATH"
RACINE=$PWD
PREPARATION="$RACINE/.preparation"

git fetch origin main
COMMIT=$(git rev-parse FETCH_HEAD)
rm -rf "$PREPARATION" && mkdir "$PREPARATION"
git archive "$COMMIT" compte shared deploy | tar -x -C "$PREPARATION"

source "$PREPARATION/deploy/bascule.sh"
basculer_depuis_git "$RACINE" compte "$COMMIT"

rm -rf "$PREPARATION"
echo "Compte Indé'Form est à jour : $(git -C "$RACINE" log -1 --format='%h %s')"
