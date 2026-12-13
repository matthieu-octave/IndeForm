# Déploiement sur Vercel (en plus de PlanetHoster)

PlanetHoster reste le déploiement principal (`deploy/serveur.sh`). Vercel héberge une seconde copie des trois applications dans **un seul projet**, avec Vercel Services (en bêta).

## Ce que contient le dépôt
- `vercel.json` déclare trois services en conteneur : `compte`, `form-pilot` et `form-studio`. Chaque service construit le `Dockerfile` de son application. Le contexte de construction est la racine du dépôt, pour atteindre `shared/`.
- `deploy/vercel/demarrer.sh` est le démarrage commun : caches Laravel, migrations facultatives, puis FrankenPHP sur `$PORT`.
- `.dockerignore` exclut du contexte les dépendances, les `.env`, les bases SQLite et le journal.

## Routage public
| Adresse | Service |
|---|---|
| `pilot-vercel.mowd.fr` | form-pilot |
| `studio-vercel.mowd.fr` | form-studio |
| toute autre adresse (dont les prévisualisations) | compte |

Les adresses de prévisualisation n'ont qu'un seul nom d'hôte : seul le Compte y répond.

## Liaisons
`form-pilot` et `form-studio` reçoivent l'adresse interne du Compte dans `INDEFORM_INTERNAL_URL`. Ne pas la définir à la main. Elle ne sert qu'aux appels de serveur à serveur (`/oauth/token`, `/api/v1/me`, `/api/v1/events`). Les redirections du navigateur gardent `INDEFORM_URL`.

## Variables à définir dans le projet Vercel (par service)
Vercel partage les variables entre les trois services du projet. Une variable propre à un service porte le préfixe `COMPTE__`, `PILOT__` ou `STUDIO__`. Au démarrage, `deploy/vercel/demarrer.sh` la recopie sans préfixe dans le seul conteneur concerné : `PILOT__DB_USERNAME` devient `DB_USERNAME` pour Form'Pilot. La version préfixée l'emporte sur une variable commune du même nom.

- `APP_KEY`, `APP_URL` (adresse Vercel de l'application).
- Base de données **externe** : `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`. Le disque d'un conteneur est effacé à chaque démarrage : SQLite n'y survit pas.
- `SESSION_DRIVER=database`, `CACHE_STORE=database`. Form'Pilot et Form'Studio : `AUTH_MODE=indeform`, `INDEFORM_URL`, `INDEFORM_CLIENT_ID`, `INDEFORM_CLIENT_SECRET`, `INDEFORM_REDIRECT_URI`.
- Liens entre applications (en-tête commun) : `INDEFORM_COMPTE_URL`, `INDEFORM_PILOT_URL`, `INDEFORM_STUDIO_URL`.
- `MIGRER_AU_DEMARRAGE=1` le temps d'appliquer les migrations, puis le retirer.

## Limites connues
- Fichiers déposés (`storage/app`) : non conservés. Les captures des retours du Compte vont sur Supabase Storage avec `FEEDBACK_DISK=s3` (voir `docs/deploiement-supabase.md`, étape 4).
- Tâches planifiées : `schedule:run` ne tourne pas sur Vercel. Les Vercel Schedules `compte-quotidien` et `pilot-horaire` appellent `/_planificateur/…` avec `CRON_SECRET` (étape 5 du même document). File d'attente de Form'Pilot : `QUEUE_CONNECTION=sync`.
- Dans la base du Compte Vercel, les adresses des modules (table `modules`, colonne `base_url`) et les clients OAuth doivent pointer vers les adresses Vercel.

## Tester une image en local
```
docker build -f form-pilot/Dockerfile -t form-pilot .
docker run --rm -p 8080:8080 -e PORT=8080 -e APP_KEY=base64:... form-pilot
```
