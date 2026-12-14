# Bascule de Form’Pilot de SQLite vers MySQL

Form’Pilot tourne aujourd’hui sur SQLite (`~/apps/formpilot-dev/database/database.sqlite`). Le Compte et Form’Studio sont déjà sur MySQL. Le code est prêt pour MySQL / MariaDB :

- la suite de tests tourne aussi sur MySQL 8.0 et MariaDB 10.11 en CI (job `tests-mysql`) ;
- `php artisan formpilot:sauvegarder` utilise `mysqldump` quand la base est MySQL (`~/backups/formpilot/formpilot-AAAA-MM-JJ_HHMMSS.sql.gz`, 14 jours gardés, même cron 3 h 30) ;
- `php artisan formpilot:transferer-sqlite FICHIER` recopie une base SQLite dans la base actuelle (identifiants conservés, transaction unique, comptage table par table, refus si la cible n’est pas vide ou pas au même niveau de migrations).

Tant que le `.env` du serveur garde `DB_CONNECTION=sqlite`, rien ne change en production.

## Avant de commencer

- Le déploiement de la version qui contient la commande de transfert doit être terminé (vérifier à l’étape 1).
- Prévoir 15 minutes : Form’Pilot est en maintenance pendant la bascule.
- Commandes à coller une par une dans le terminal SSH, depuis `~/apps/formpilot-dev`.

## 0. Créer la base dans le panneau N0C

Bases de données → MySQL → créer une base (par exemple `…_formpilot`), un utilisateur dédié avec un mot de passe fort, et lui donner tous les droits sur cette base seulement. Interclassement `utf8mb4_unicode_ci` si le choix est proposé. Noter le nom exact de la base et de l’utilisateur (N0C ajoute un préfixe).

## 1. Vérifier le code et l’outil de sauvegarde

```
cd ~/apps/formpilot-dev
```

```
php artisan list formpilot
```

La liste doit contenir `formpilot:transferer-sqlite`.

```
which mysqldump
```

Doit afficher un chemin (sinon, renseigner `BACKUP_MYSQLDUMP=chemin` dans le `.env` à l’étape 5).

## 2. Mettre en maintenance

```
php artisan down
```

## 3. Sauvegarder SQLite et le .env

```
php artisan formpilot:sauvegarder
```

```
gunzip -c "$(ls -1t ~/backups/formpilot/formpilot-*.sqlite.gz | head -n 1)" > ~/backups/formpilot/avant-mysql.sqlite
```

```
cp .env ~/backups/formpilot/env-avant-mysql && chmod 600 ~/backups/formpilot/env-avant-mysql ~/backups/formpilot/avant-mysql.sqlite
```

## 4. Relever l’hôte MySQL utilisé par le Compte

```
grep -E '^DB_(HOST|PORT)=' ~/apps/compte-src/compte/.env
```

## 5. Basculer le .env

```
nano .env
```

Remplacer la ligne `DB_CONNECTION=sqlite` (et supprimer une éventuelle ligne `DB_DATABASE=` pointant vers le fichier SQLite) par :

```
DB_CONNECTION=mysql
DB_HOST=(valeur relevée à l’étape 4)
DB_PORT=(valeur relevée à l’étape 4)
DB_DATABASE=nom_exact_de_la_base
DB_USERNAME=nom_exact_de_l_utilisateur
DB_PASSWORD="mot_de_passe"
```

Enregistrer (Ctrl+O, Entrée) et quitter (Ctrl+X). Puis :

```
php artisan config:clear
```

## 6. Créer les tables dans MySQL

```
php artisan migrate --force
```

## 7. Recopier les données

Simulation (n’écrit rien, affiche le nombre de lignes par table) :

```
php artisan formpilot:transferer-sqlite ~/backups/formpilot/avant-mysql.sqlite --simulation
```

Transfert réel :

```
php artisan formpilot:transferer-sqlite ~/backups/formpilot/avant-mysql.sqlite
```

Le tableau final doit afficher « OK » sur chaque ligne (dont 30 lignes ou plus pour `interventions`) et le message « Transfert terminé ».

## 8. Remettre en service

```
php artisan optimize
```

```
php artisan formpilot:sauvegarder
```

Doit produire un fichier `formpilot-….sql.gz`.

```
php artisan up
```

Vérifier dans le navigateur : connexion, Tableau de bord, liste des interventions, une fiche client, l’agenda.

## Retour arrière (en cas de problème)

Les données saisies après la bascule seraient perdues : à faire tout de suite si quelque chose cloche.

```
cp ~/backups/formpilot/env-avant-mysql .env
```

```
php artisan optimize:clear && php artisan optimize && php artisan up
```

Le fichier `database/database.sqlite` n’a pas été modifié par la bascule.

## Après quelques jours sans souci

- Le fichier `database/database.sqlite` (et `-wal`, `-shm`) peut être archivé puis supprimé du serveur ; `avant-mysql.sqlite` reste dans `~/backups/formpilot`.
- Les anciennes sauvegardes `.sqlite.gz` disparaissent seules après 14 jours.
