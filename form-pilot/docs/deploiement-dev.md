# Déployer Form’Pilot sur un hébergement de développement

## Instance PlanetHoster existante

L’instance de développement utilise `https://pilot-indeform.mowd.fr`. Le code Laravel, la configuration et SQLite sont dans `~/apps/formpilot-dev`. N0C sert le dossier distinct `~/indeform/form-pilot`, qui contient un point d’entrée PHP chargeant `../../apps/formpilot-dev/public/index.php` et les fichiers publics nécessaires. Lors d’une mise à jour du CSS ou du favicon, recopier ces fichiers depuis `~/apps/formpilot-dev/public` vers la racine web. Conserver le point d’entrée, les règles de réécriture et le dossier `.well-known` de N0C.

## Installer une nouvelle instance

Le guide suppose un sous-domaine HTTPS, une instance séparée avec sa propre base et un accès SSH permettant de lancer PHP et Composer. Pour ce premier environnement, SQLite convient sur un stockage local persistant. Prévoir une base vide et un compte de test dédié.

## Prérequis côté hébergeur

- PHP 8.2 ou supérieur en CLI et côté web, avec les extensions Laravel, `pdo_sqlite` et cURL. Composer 2 est utilisé sur le serveur.
- Sous-domaine avec certificat HTTPS et racine web réglable sur le dossier `public/` de Form’Pilot. Sous Apache, autoriser les règles de réécriture de `public/.htaccess`. Sous Nginx, envoyer les URL qui ne correspondent pas à un fichier statique vers `public/index.php`, via PHP-FPM.
- Droits d’écriture pour PHP sur `storage/`, `bootstrap/cache/` et le répertoire de la base SQLite. Si l’hébergeur ne propose qu’un système de fichiers réseau ou éphémère, choisir une base MySQL dédiée et vérifier les migrations sur cet hébergement.
- La tâche cron est facultative pour les imports manuels. Elle est nécessaire pour l’import automatique.

Les pages actives chargent leurs fichiers CSS depuis `public/`. Le déploiement de cette version ne nécessite ni compilation Vite ni processus Node.js.

## Première installation

Extraire l’archive source dans le répertoire applicatif, par exemple `/home/mon-compte/apps/formpilot-dev`. Régler la racine web du sous-domaine sur `/home/mon-compte/apps/formpilot-dev/public`.

Depuis le répertoire applicatif, créer le fichier de configuration du serveur une seule fois.

```sh
test ! -e .env && cp .env.staging.example .env
chmod 600 .env
```

Dans `.env`, renseigner l’URL HTTPS effective dans `APP_URL` et conserver `APP_DEBUG=false`. Conserver aussi `SESSION_DRIVER=file` et `CACHE_STORE=file` : stockées dans SQLite, la session et le cache imposent une écriture en base à chaque clic, ce qui coûtait environ 60 ms par écriture sur PlanetHoster. La base SQLite fonctionne en journal WAL, qui crée les fichiers `database.sqlite-wal` et `database.sqlite-shm` à côté de la base : les sauvegarder avec elle et les exclure des copies de code (`--exclude 'database/database.sqlite*'`). Si PHP-FPM utilise un autre compte, ajuster les droits pour lui permettre de lire ce fichier. Conserver les identifiants OAuth vides pour le premier démarrage.

```sh
composer install --no-dev --prefer-dist --no-interaction
composer check-platform-reqs --no-dev
php artisan key:generate --force
touch database/database.sqlite
php artisan migrate --force
php artisan formpilot:compte votre-adresse-de-test@example.com
php artisan optimize
```

La commande de création de compte demande un mot de passe avec une saisie masquée. Conserver la même `APP_KEY` lors des mises à jour, car les jetons OAuth sont chiffrés avec cette clé.

## Vérification avant connexion aux agendas

Remplacer l’adresse d’exemple par celle du sous-domaine.

```sh
base='https://formpilot-dev.example.com'
for route in /up /connexion /agenda /.env /.git/config /database/database.sqlite; do
  printf '%s ' "$route"
  curl -sS -o /dev/null -w '%{http_code}\n' "$base$route"
done
```

- `/up` et `/connexion` doivent répondre en 200. `/agenda` doit rediriger un visiteur anonyme vers la connexion.
- Les trois fichiers privés doivent renvoyer 403 ou 404, ou être bloqués en amont du site. Vérifier la racine web avant de poursuivre si l’un renvoie 200 ou une réponse inattendue.
- Une fois connecté, vérifier la création d’un organisme et d’une intervention de test, puis la génération d’une préparation et le téléchargement du CSV.

## Brancher Google Agenda et Outlook

Utiliser des identifiants de développement et un agenda de test. Dans Google Cloud et Microsoft Entra, déclarer les URI exactes affichées dans l’écran **Connexions**, avec le nom de domaine de développement.

```text
https://formpilot-dev.example.com/connexions/google/callback
https://formpilot-dev.example.com/connexions/outlook/callback
```

Renseigner les identifiants dans le `.env` du serveur, puis exécuter `php artisan config:cache`. Tester d’abord **Importer** sur une période courte. Vérifier l’état « À valider » dans le pilotage avant de tester **Importer et publier** sur l’agenda de test.

Si le serveur PHP est derrière un proxy qui termine HTTPS, vérifier que Laravel génère bien des liens et redirections HTTPS. Configurer les adresses de proxy de confiance selon la documentation de l’hébergeur.

## Programmer l’import automatique

Ajouter une tâche cron sous le compte qui exécute l’application. Adapter le chemin du projet et celui du PHP CLI.

```cron
* * * * * cd /home/mon-compte/apps/formpilot-dev && /usr/bin/php artisan schedule:run >> storage/logs/scheduler.log 2>&1
```

Vérifier `php artisan schedule:list` et activer l’import horaire dans **Connexions** pour chaque agenda voulu. Sans activation côté application, aucun agenda n’est importé par le planificateur.

## Mises à jour

### Migration vers les comptes isolés

Sauvegarder SQLite et le code, puis placer l’instance en maintenance avant de migrer. Pour une base déjà utilisée, renseigner l’adresse exacte du propriétaire via FORMPILOT_LEGACY_OWNER_EMAIL lors de la commande de migration. Avec un seul compte existant, la migration peut aussi le sélectionner automatiquement. Si aucun compte ne correspond ou si plusieurs comptes existent sans adresse explicite, la migration s’arrête. Créer le compte propriétaire avant la migration si la base contient des données et aucun compte.

Après la migration, vérifier que les lignes historiques appartiennent au compte prévu et réactiver le site. Le retour à l’ancienne version nécessite une restauration coordonnée du code et de la sauvegarde SQLite.

Conserver le fichier `.env` et la base SQLite du serveur. Avant de remplacer une version, sauvegarder le code, les réglages et la base avec la fonction de sauvegarde SQLite ou celle de l’hébergeur. Transférer le code, puis relancer `composer install --no-dev --prefer-dist --no-interaction`, `php artisan optimize:clear`, `php artisan migrate --force` et `php artisan optimize`. Refaire les vérifications HTTP. En cas de retour arrière, restaurer une version du code compatible avec la sauvegarde de la base.

Références [installation Laravel 12](https://laravel.com/docs/12.x/deployment) et [planification Laravel](https://laravel.com/docs/12.x/scheduling#running-the-scheduler).
