# Connexion unique Indé’Form : mise en service (lot B)

On se connecte une fois sur le Compte Indé’Form (`compte-indeform.mowd.fr`) et on entre dans chaque module sans se reconnecter.
Fonctionnement détaillé : [`spec-compte-indeform.md`](spec-compte-indeform.md) § 4 à 7.

## Ce qui est en place
**Compte Indé’Form** (`compte/`)
- Laravel Passport : un client OAuth confidentiel par module, PKCE, aucun écran de consentement pour les modules de la suite. Jeton d’accès 1 h, jeton de rafraîchissement 30 jours (renouvelé à chaque usage).
- `GET /api/v1/me` (portée `profile`) : utilisateur, espace, statut de chaque module du catalogue (`none` s’il n’est pas souscrit), adresse de Mon compte. 120 requêtes par minute.
- Déconnexion globale : « Se déconnecter » sur le Compte, ou `GET /deconnexion?retour=<url d’un module>` appelé par un module. La session du Compte est fermée et **tous les jetons de l’utilisateur sont révoqués**. Le retour n’est accepté que vers l’adresse d’un module du catalogue.
- Suspendre un compte dans la console révoque aussi ses jetons.
- Commandes : `compte:client-oauth <module>`, `compte:import-studio <fichier>`.

**Form’Studio** (`form-studio/`)
- Interrupteur `AUTH_MODE` : `local` (ancienne connexion par mot de passe) ou `indeform` (connexion unique).
- En mode `indeform` : `/connexion` renvoie directement vers le Compte ; un compte inconnu de Studio est créé à la volée avec son espace (rapprochement par UUID, jamais par e-mail).
- Toutes les 15 minutes au plus, Studio revérifie auprès du Compte : jeton révoqué → déconnexion ; module absent, suspendu ou résilié → page « Form’Studio n’est pas activé » ; `grace` → lecture seule et export.
- Inscription, mot de passe oublié, changement de nom, d’e-mail et de mot de passe : retirés de Studio (lien vers le Compte). Studio garde l’export de ses données et la suppression de ses données.
- Commandes : `studio:export-accounts`, `studio:link-accounts <fichier>`.

Pas encore : la purge automatique des données de Studio quand un espace est supprimé sur le Compte (journal d’événements, lot C).

## Mise en service, dans cet ordre (Matthieu, en SSH)

### 1. Compte Indé’Form
```bash
php -m | grep -i -E 'sodium|openssl'      # les deux doivent apparaître (Passport en a besoin)
cd ~/apps/compte-src && git pull origin main && bash compte/deploy.sh
cd ~/apps/compte-src/compte
php artisan passport:keys                 # une seule fois : crée storage/oauth-private.key et oauth-public.key
php artisan compte:client-oauth studio    # affiche 3 lignes INDEFORM_… à copier (le secret ne sera plus affiché)
```
Les deux fichiers de clés ne sont pas dans Git : ils restent sur le serveur (les sauvegarder avec le `.env`). Les perdre déconnecte simplement tout le monde ; on en recrée avec `passport:keys --force`.

### 2. Form’Studio, encore en mode local
```bash
cd ~/apps/form-studio-src && git pull origin main && bash form-studio/deploy.sh   # ajoute les UUID
cd ~/apps/form-studio-src/form-studio
php artisan studio:export-accounts > $HOME/comptes-studio.json
```

### 3. Reprise des comptes sur le Compte
```bash
cd ~/apps/compte-src/compte
php artisan compte:import-studio $HOME/comptes-studio.json --correspondances=$HOME/correspondances.json
```
- Chaque compte Studio est créé sur le Compte avec le **même UUID et le même mot de passe**, et Form’Studio y est activé.
- Un compte dont l’adresse existe déjà sur le Compte (c’est sans doute ton cas) est relié au compte existant ; la commande écrit alors `correspondances.json` et le signale. Dans ce cas seulement :
```bash
cd ~/apps/form-studio-src/form-studio && php artisan studio:link-accounts $HOME/correspondances.json
```
Puis supprimer les fichiers (ils contiennent les empreintes des mots de passe) : `rm $HOME/comptes-studio.json $HOME/correspondances.json`.
La commande d’import peut être relancée sans risque : elle ne crée rien en double.

### 4. Bascule de Studio
Dans `~/apps/form-studio-src/form-studio/.env` :
```
AUTH_MODE=indeform
INDEFORM_URL=https://compte-indeform.mowd.fr
INDEFORM_CLIENT_ID=<ligne affichée à l’étape 1>
INDEFORM_CLIENT_SECRET=<ligne affichée à l’étape 1>
INDEFORM_REDIRECT_URI=https://studio-indeform.mowd.fr/auth/indeform/callback
```
Puis `php artisan config:cache`.

### 5. Vérifier
1. Ouvrir https://studio-indeform.mowd.fr : on arrive sur la connexion du Compte (ou directement dans Studio si l’on y est déjà connecté), puis dans la bibliothèque, avec ses modules habituels.
2. Depuis le tableau de bord du Compte, la tuile Form’Studio ouvre Studio sans redemander le mot de passe.
3. « Se déconnecter » dans Studio ramène à la connexion du Compte ; rouvrir Studio redemande la connexion.

### Retour arrière (pendant 2 semaines)
`AUTH_MODE=local` dans le `.env` de Studio, puis `php artisan config:cache` : l’ancienne connexion par mot de passe revient, rien n’est perdu. La colonne `password` de Studio sera supprimée plus tard, une fois la connexion unique éprouvée.

## Réunir deux comptes en un seul
Cas typique : un compte créé sur le Compte (par exemple le compte administrateur) et un compte repris de Studio avec une autre adresse. Le compte **gardé** conserve son adresse, son mot de passe, son type et ses droits d’administration ; le **doublon** est supprimé (suppression douce, son adresse est libérée et notée dans la fiche) et toutes ses données Studio passent sur le compte gardé.

```bash
# 0. Sauvegardes
bash ~/apps/compte-src/compte/backup.sh
bash ~/apps/form-studio-src/form-studio/backup.sh

# 1. Mise à jour du code des deux côtés
cd ~/apps/compte-src && git pull origin main && bash compte/deploy.sh
cd ~/apps/form-studio-src && git pull origin main && bash form-studio/deploy.sh

# 2. Sur le Compte : fusion (résumé affiché, confirmation demandée)
cd ~/apps/compte-src/compte
php artisan compte:merge-accounts <adresse-du-doublon> <adresse-du-compte-gardé> --correspondances=$HOME/fusion.json

# 3. Sur Studio : rattacher les données au compte gardé
cd ~/apps/form-studio-src/form-studio
php artisan studio:link-accounts $HOME/fusion.json --fusionner
rm $HOME/fusion.json
```
- Les accès aux modules du doublon passent sur l’espace gardé ; si les deux espaces ont le même module, le statut le plus large l’emporte (actif > essai > lecture seule > suspendu > résilié).
- Les jetons du doublon sont révoqués : s’il était ouvert quelque part, il est déconnecté dans les 15 minutes.
- Sur Studio, si le compte gardé n’y est encore jamais entré, le compte Studio prend simplement ses identifiants ; s’il y est déjà entré (espace vide créé à la première connexion), modules et modèles sont versés dans son espace et l’ancien compte Studio est supprimé. Relancer la commande ne fait rien de plus.
- Ensuite, se connecter à Studio avec le compte gardé : on y retrouve ses modules. L’adresse libérée peut devenir celle du compte gardé via « Mon compte ».

## Brancher un autre module
`php artisan compte:client-oauth pilot` (ou `stats`, `quali`…), puis suivre la fiche d’intégration du module. Pour Form’Pilot : `/mnt/project-files/notes/integration-pilot-connexion-unique.md` (dossier du projet) et la spec § 10.
