# Déploiement automatique (GitHub Actions)

Après la fusion d'une PR dans `main`, le workflow **Déploiement** (`.github/workflows/deploiement.yml`) se connecte en SSH au serveur PlanetHoster N0C et met à jour **les seules applis modifiées** :

| Dossier modifié | Ce qui est fait sur le serveur |
| --- | --- |
| `form-pilot/` | `php artisan formpilot:sauvegarder`, copie du code actuel dans `~/backups/formpilot-code/` (10 dernières), bascule du code (sans `.env`, base, `storage/`), copie de `app.css` et des favicons dans `~/indeform/form-pilot/` |
| `compte/` | `compte/backup.sh` puis `compte/deploy.sh` |
| `form-studio/` | `form-studio/backup.sh` puis `form-studio/deploy.sh` |

La bascule est commune aux trois applis (`deploy/bascule.sh`) :

1. Si `composer.json` ou `composer.lock` a changé, les dépendances sont préparées à côté. L'ancienne version continue de répondre.
2. Si les dépendances ou les migrations changent, une page de maintenance (503, rechargée toutes les 10 s) s'affiche quelques secondes. Sinon, il n'y a pas d'interruption.
3. Code et dépendances basculent ensemble, puis viennent les migrations et les caches.
4. Si une étape échoue, le code et les dépendances précédents sont remis en service. Les migrations déjà passées ne sont pas annulées.

Une maintenance posée à la main (`php artisan down`) n'est pas levée par le déploiement.

Le script exécuté est `deploy/serveur.sh`, envoyé par SSH à chaque fois : rien à installer sur le serveur.
Les sites statiques (`sites/`) ne sont pas concernés.

Lancement à la main : onglet **Actions** > **Déploiement** > **Run workflow**, puis choisir l'appli (`test` vérifie seulement la connexion, `tout` met à jour les trois).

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

- Le journal de chaque déploiement est dans l'onglet **Actions**. En cas d'échec, l'appli revient à la version précédente et les applis suivantes ne sont pas mises à jour.
- Message « .vendor-ancien existe » : une bascule a été coupée net (serveur arrêté, par exemple). Ce dossier contient les dépendances d'avant ; vérifier l'appli, puis le supprimer ou le remettre à la place de `vendor/`.
- Retour arrière Form'Pilot : le code précédent est dans `~/backups/formpilot-code/`, la base dans `~/backups/formpilot/` (restauration : voir `form-pilot/docs/deploiement-dev.md`).
- Révoquer l'accès de GitHub : retirer la ligne `github-actions-indeform` de `~/.ssh/authorized_keys` et supprimer le secret `DEPLOY_SSH_KEY`.
- Si N0C refuse les connexions SSH venant de GitHub (pare-feu par adresse IP), solution de repli : une tâche cron sur le serveur qui compare toutes les 5 minutes le dernier commit de `main` au dernier déployé et lance `deploy/serveur.sh` (aucun secret nécessaire, le dépôt étant public).
