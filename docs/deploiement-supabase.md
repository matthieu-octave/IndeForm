# Plan : copie d'Indé'Form sur Supabase (PostgreSQL) et Vercel

Objectif : tester Supabase avec une **copie** de la suite (Compte, Form'Pilot, Form'Studio), sans toucher à la bêta en production sur PlanetHoster.

## Principes

- **La production ne bouge pas.** PlanetHoster reste déployé par `deploiement.yml` à chaque fusion dans `main`. La copie ne partage ni base, ni clés, ni fichiers avec la prod.
- **Branche `vercel-supabase`.** Le projet Vercel des applis a `vercel-supabase` comme branche de production, et les PR de la copie visent cette branche. `deploiement.yml` ne réagit qu'à `main` : une fusion dans `vercel-supabase` ne touche jamais PlanetHoster. Reporter régulièrement `main` dans `vercel-supabase`, puis, une fois la copie validée, une seule PR `vercel-supabase` → `main`.
- **Un seul code.** Les applis restent compatibles MySQL, SQLite et PostgreSQL. Les tests GitHub tournent aussi sur PostgreSQL pour le garantir.
- **Données en France.** Projet Supabase en région `eu-west-3` (Paris), applis Vercel en région `cdg1` (Paris).
- **Connexion unique inchangée.** On garde Laravel Passport. Supabase Auth n'est pas utilisé dans ce lot.

## Architecture cible

| Élément | Où | Remarque |
|---|---|---|
| Compte, Form'Pilot, Form'Studio | Vercel Services (`vercel.json`, conteneurs FrankenPHP) | Déjà prêt dans le dépôt |
| Bases | Supabase `indeform-staging`, une base Postgres, **un schéma par appli** : `compte`, `pilot`, `studio` | Un utilisateur Postgres par appli, limité à son schéma |
| Fichiers déposés | Supabase Storage (protocole S3), un bucket privé par appli | Remplace `storage/app`, effacé à chaque démarrage de conteneur |
| Tâches planifiées | Vercel Schedules, qui appellent `schedule:run` à travers une route protégée | Voir étape 5 |
| E-mails | Même SMTP que la prod, adresse d'expéditeur distincte si possible | Préfixer les sujets par « [Test] » |

Adresses : `compte-vercel.mowd.fr` (à ajouter), `pilot-vercel.mowd.fr`, `studio-vercel.mowd.fr`. Ce sont des sous-domaines à un seul niveau, à cause du certificat Cloudflare.

## Étape 0 : prérequis (Matthieu)

1. ~~**Libérer une place de projet gratuit**~~ (fait : « Test » en pause) : mettre en pause ou supprimer un des 2 projets gratuits actifs (« Test » est vide). Une autre solution est de passer l'organisation sur l'offre Pro (25 $/mois) : pas de mise en pause après 7 jours d'inactivité, sauvegardes quotidiennes conservées 7 jours.
2. ~~Créer le projet `indeform-staging` en `eu-west-3`.~~ Fait le 13/12/2026 (« Test » mis en pause pour libérer la place). Reste à réinitialiser le mot de passe `postgres` (Database > Settings) et à le ranger dans le gestionnaire de mots de passe, jamais dans le dépôt.
3. Créer le projet Vercel depuis le dépôt GitHub `IndeForm` (Vercel Services est en bêta). Régler la région des fonctions sur **Paris (`cdg1`)**.

## Étape 1 : base de données

1. **Fait le 13/12/2026** sur `indeform-staging` (référence `ojljzixzekorjnnnqbcf`, migration `indeform_schemas_et_roles`) :
   ```sql
   create role app_compte login;                                      -- sans mot de passe
   grant app_compte to postgres with inherit false, set true;         -- requis en PostgreSQL 16+
   create schema compte authorization app_compte;                     -- app_compte possède son schéma
   alter role app_compte set search_path = compte;
   -- idem pour app_pilot (schéma pilot) et app_studio (schéma studio)
   ```
   Il reste à **définir les mots de passe à la main** dans l'éditeur SQL de Supabase (`alter role app_compte password '…';`), pour qu'ils ne passent jamais par une conversation ni par le dépôt. Chaque utilisateur ne voit que son schéma.
   Les schémas `compte`, `pilot` et `studio` ne sont pas exposés par l'API REST de Supabase. Les tables ne sont joignables que par les applis.
2. **Connexion depuis Vercel par le pooler Supavisor**, pas par l'adresse directe `db.<ref>.supabase.co`, qui n'est joignable qu'en IPv6 :
   - hôte `aws-0-eu-west-3.pooler.supabase.com` (à recopier depuis Supabase > Connect) ;
   - port **5432, mode session**. C'est le plus simple avec Laravel, qui utilise des requêtes préparées ;
   - utilisateur `app_compte.<ref>`, au format `rôle.référence-du-projet` ;
   - `DB_SSLMODE=require`.
   Si le nombre de connexions devient un problème, passer au mode transaction (port 6543) avec `PDO::ATTR_EMULATE_PREPARES => true`.
3. Dans `config/database.php` des trois applis : `'search_path' => env('DB_SCHEMA', 'public')`.

## Étape 2 : compatibilité PostgreSQL du code (fait le 13/12/2026)

Les trois suites de tests passent sur PostgreSQL. Elles ont aussi été lancées avec un utilisateur restreint propriétaire de son seul schéma, comme `app_compte` sur Supabase, et les trois applis partageaient alors une même base sans pouvoir lire les schémas des autres.

| Fichier | Problème | Correction |
|---|---|---|
| `*/config/database.php`, `*/.env.example` | Schéma PostgreSQL figé à `public` | `DB_SCHEMA` (défaut `public`) et `DB_SSLMODE` réglables partout |
| `compte/app/Support/Usage.php` | Taille de la base mesurée seulement en MySQL ou SQLite | Branche PostgreSQL limitée aux schémas du Compte (`current_schemas`) ; test `UsageTest` |
| `form-pilot/app/Models/Intervention.php` + `app/Casts/HeureMinute.php` | Colonnes `time` : PostgreSQL et MySQL renvoient `09:00:00`, SQLite `09:00`. Une resynchronisation d'agenda croyait l'intervention modifiée et la repassait à valider | Cast `HeureMinute` : toujours `HH:MM`, comparaison sans les secondes |
| `form-pilot/routes/console.php` | Sauvegarde `VACUUM INTO` (SQLite) planifiée chaque nuit quelle que soit la base | Planifiée seulement sur SQLite ; ailleurs, l'hébergeur de la base sauvegarde |
| `.github/workflows/*-tests.yml` | Tests seulement sur SQLite | Matrice SQLite + PostgreSQL 17 |

Hors de ce lot : sur **MySQL / MariaDB**, les migrations de Form'Pilot échouent (`2026_11_28_000000_add_business_profile_and_invoice_tracking.php` supprime un index unique encore utilisé par une clé étrangère). C'est sans effet sur la prod actuelle (Form'Pilot y est en SQLite), mais à corriger avant tout passage de Form'Pilot à MySQL.

## Étape 3 : hébergement des applis sur Vercel

Déjà décrit dans `docs/deploiement-vercel.md`. Vercel ne connaît que des variables de projet : les valeurs propres à une appli (`APP_KEY`, `APP_URL`, `DB_USERNAME`, `DB_PASSWORD`, `DB_SCHEMA`, client OAuth) prennent le préfixe `COMPTE__`, `PILOT__` ou `STUDIO__`, les autres sont communes. Valeurs vues par chaque appli :

```
APP_ENV=staging
APP_DEBUG=false
APP_KEY=<nouvelle clé, différente de la prod>
APP_URL=https://<adresse Vercel de l'appli>
DB_CONNECTION=pgsql
DB_HOST=aws-0-eu-west-3.pooler.supabase.com
DB_PORT=5432
DB_DATABASE=postgres
DB_USERNAME=app_<appli>.<ref>
DB_PASSWORD=<mot de passe du rôle>
DB_SCHEMA=<compte|pilot|studio>
DB_SSLMODE=require
SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=sync
MIGRER_AU_DEMARRAGE=1   # le temps de la première migration, puis retirer
```

Compte uniquement : **clés Passport en variables** (`PASSPORT_PRIVATE_KEY`, `PASSPORT_PUBLIC_KEY`), puisque les fichiers de clés ne survivent pas à un redémarrage. Il faut de nouvelles clés, générées avec `php artisan passport:keys` en local, et jamais celles de la prod.

## Étape 4 : fichiers (Supabase Storage)

Seul le Compte stocke des fichiers : les captures d'écran jointes aux retours de la bêta.

- Bucket privé `compte` dans `indeform-staging`. Créer des clés d'accès S3 dans Supabase > Storage > S3 Connection.
- Variables du service `compte` : `FEEDBACK_DISK=s3`, `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_ENDPOINT=https://<ref>.supabase.co/storage/v1/s3`, `AWS_DEFAULT_REGION=eu-west-3`, `AWS_USE_PATH_STYLE_ENDPOINT=true`, `AWS_BUCKET=compte`.
- Le code est prêt : disque réglable (`compte.feedback_disk`, défaut `local`) et `league/flysystem-aws-s3-v3` installé.

## Étape 5 : tâches planifiées

Sur Vercel, aucun cron ne lance `schedule:run`. Deux **Vercel Schedules** (dans `vercel.json`) appellent des routes protégées, qui lancent directement les commandes. On ne passe pas par `schedule:run`, parce que Vercel décale chaque exécution de quelques minutes (15 min sur l'offre gratuite) et `schedule:run` ne trouverait alors aucune tâche due.

| Schedule | Heure (Paris) | Route | Commandes |
|---|---|---|---|
| `compte-quotidien` | 2 h 30 | `POST /_planificateur/compte/quotidien` | `compte:purger-journaux`, `compte:expirer-acces` |
| `pilot-horaire` | chaque heure | `POST /_planificateur/pilot/horaire` | `formpilot:importer-agendas`, `formpilot:lire-journal-compte` |

- Variable **`CRON_SECRET`** (au moins 16 caractères aléatoires) sur les services `compte` et `form-pilot`. Vercel l'envoie dans `Authorization: Bearer …`. Sans elle, les routes répondent 404 : c'est le cas sur PlanetHoster, où rien ne change.
- La sauvegarde `formpilot:sauvegarder` ne concerne que SQLite. Sur Supabase, ce sont les sauvegardes de Supabase qui comptent (quotidiennes sur l'offre Pro).
- Cible `path` plutôt que `function` : les applis sont des conteneurs, et une cible `path` fonctionne avec n'importe quel service.

## Étape 6 : données

1. **D'abord des données de test** : `php artisan migrate --seed`, puis un compte administrateur avec `compte:create-user … --admin`.
2. Dans la base du Compte de la copie, faire pointer `modules.base_url` et les clients OAuth vers les adresses Vercel.
3. **Plus tard, une copie réelle**, seulement si elle est décidée (voir RGPD) : `pgloader` sait copier MySQL vers PostgreSQL (Compte, Studio) et SQLite vers PostgreSQL (Pilot), dans le bon schéma. Ensuite, recaler les séquences et comparer le nombre de lignes par table.

## Étape 7 : RGPD

- Supabase et Vercel deviennent des **sous-traitants**. Ce sont des sociétés américaines, même si les données sont à Paris. Il faut signer leurs DPA et les ajouter au registre et à la liste des sous-traitants.
- Tant que la copie ne contient que des données de test, pas d'impact sur les bêta-testeurs. Copier leurs vraies données exige de mettre à jour la politique de confidentialité avant.

## Étape 8 : bilan du test

À mesurer pendant 2 à 4 semaines : temps de réponse des pages (Vercel + Supabase contre PlanetHoster), stabilité des connexions au pooler, coût réel, confort d'administration (tableau de bord, sauvegardes, logs). Ensuite, décider de garder PlanetHoster, de basculer, ou de faire un mélange (par exemple Supabase seulement pour Form'Stats).

## Répartition

| Qui | Quoi |
|---|---|
| Matthieu | Étape 0 (place de projet, projet Vercel, région), DNS Cloudflare, secrets et variables Vercel, DPA |
| Claude | Schémas et rôles Supabase, PR de compatibilité PostgreSQL (étape 2), CI PostgreSQL, disque S3, route du planificateur, script de copie `pgloader` |
