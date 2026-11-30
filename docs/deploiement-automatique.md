# Déploiement automatique (GitHub Actions)

Après la fusion d'une PR dans `main`, le workflow **Déploiement** (`.github/workflows/deploiement.yml`) se connecte en SSH au serveur PlanetHoster N0C et met à jour **les seules applis modifiées** :

| Dossier modifié | Ce qui est fait sur le serveur |
| --- | --- |
| `form-pilot/` | `php artisan formpilot:sauvegarder`, copie du code actuel dans `~/backups/formpilot-code/` (10 dernières), rsync du code (sans `.env`, base, `storage/`, `vendor/`), `composer install` si `composer.lock` a changé, `migrate --force`, `optimize:clear` + `optimize`, copie de `app.css` dans `~/indeform/form-pilot/css/` |
| `compte/` | `compte/backup.sh` puis `compte/deploy.sh` |
| `form-studio/` | `form-studio/backup.sh` puis `form-studio/deploy.sh` |
| `sites/` | copie de `sites/indeform/` dans `~/public_html/indeform/` (https://mowd.fr/indeform/) et de `sites/formpilot/` dans son sous-dossier `formpilot/`, sans rien supprimer sur le serveur |

Le script exécuté est `deploy/serveur.sh`, envoyé par SSH à chaque fois : rien à installer sur le serveur.

Lancement à la main : onglet **Actions** > **Déploiement** > **Run workflow**, puis choisir l'appli (`test` vérifie seulement la connexion, `tout` met à jour tout).

## Mise en place (une seule fois)

La clé est créée sur le serveur lui-même, puis la partie privée est copiée dans GitHub et effacée du serveur.
Commandes à coller **une par une** dans la session SSH habituelle.

1. Dossier des clés :
   ```
   mkdir -p ~/.ssh && chmod 700 ~/.ssh
   ```
2. Clé dédiée à GitHub, sans phrase de passe :
   ```
   ssh-keygen -t ed25519 -N "" -C github-actions-indeform -f ~/.ssh/github_deploiement
   ```
3. Autoriser cette clé (option `restrict` : pas de redirection de ports ni de terminal) :
   ```
   echo "restrict $(cat ~/.ssh/github_deploiement.pub)" >> ~/.ssh/authorized_keys && chmod 600 ~/.ssh/authorized_keys
   ```
   Si N0C ignore ce fichier, importer à la place la clé publique (`cat ~/.ssh/github_deploiement.pub`) dans N0C > Accès SSH > Clés SSH.
4. Afficher la clé privée et la copier entièrement (de `-----BEGIN` à `END … KEY-----` inclus) :
   ```
   cat ~/.ssh/github_deploiement
   ```
5. Empreinte du serveur (pour que GitHub vérifie qu'il parle bien au bon serveur) ; copier les lignes affichées qui commencent par `[node44-eu.n0c.com]` :
   ```
   ssh-keyscan -p 5022 node44-eu.n0c.com
   ```
6. Une fois les secrets enregistrés (ci-dessous), effacer la clé privée du serveur :
   ```
   rm ~/.ssh/github_deploiement
   ```

Secrets GitHub : https://github.com/matthieu-octave/IndeForm/settings/secrets/actions/new (un secret par nom) :

| Nom | Valeur |
| --- | --- |
| `DEPLOY_SSH_KEY` | la clé privée de l'étape 4 |
| `DEPLOY_KNOWN_HOSTS` | les lignes de l'étape 5 |
| `DEPLOY_HOST` | `node44-eu.n0c.com` |
| `DEPLOY_USER` | l'utilisateur SSH N0C |
| `DEPLOY_PORT` | le port SSH (5022 chez N0C ; facultatif si c'est 5022) |

Vérification : Actions > Déploiement > Run workflow > `test`. Le journal doit afficher la version de PHP et `OK` devant chaque dossier.

## En cas de problème

- Le journal de chaque déploiement est dans l'onglet **Actions**. Un échec s'arrête à l'étape fautive : les étapes suivantes ne sont pas faites.
- Retour arrière Form'Pilot : le code précédent est dans `~/backups/formpilot-code/`, la base dans `~/backups/formpilot/` (restauration : voir `form-pilot/docs/deploiement-dev.md`).
- Révoquer l'accès de GitHub : retirer la ligne `github-actions-indeform` de `~/.ssh/authorized_keys` et supprimer le secret `DEPLOY_SSH_KEY`.
- Si N0C refuse les connexions SSH venant de GitHub (pare-feu par adresse IP), solution de repli : une tâche cron sur le serveur qui compare toutes les 5 minutes le dernier commit de `main` au dernier déployé et lance `deploy/serveur.sh` (aucun secret nécessaire, le dépôt étant public).
