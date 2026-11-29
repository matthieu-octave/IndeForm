# Form’Pilot

*Une solution Indé’Form.* Application Laravel de pilotage des interventions et de préparation de facturation pour les formateurs indépendants.

## Démarrer le projet

Pré-requis : PHP 8.2+, Composer et l’extension SQLite.

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
php artisan migrate
php artisan formpilot:compte votre-adresse@example.com
php artisan serve --host=127.0.0.1 --port=8000
```

L’application est alors disponible sur `http://127.0.0.1:8000`.

La commande de création demande le mot de passe avec une saisie masquée. Pour le remplacer, relancez-la avec la même adresse et `--reset`. Chaque compte dispose de ses propres données (clients, interventions, préparations, connexions agenda et profil d’entreprise), isolées des autres comptes. La commande ci-dessus crée un compte ; il n’existe pas encore d’inscription publique ni d’invitation. Depuis l’onglet **Entreprise**, chaque compte enregistre les coordonnées utilisées dans l’export de facturation.

## Landings

Les landings autonomes Form’Pilot et Indé’Form ne font plus partie de l’application : elles se trouvent à la racine de la solution, dans `../sites/formpilot/` et `../sites/indeform/`. Ouvrez leur `index.html` directement dans le navigateur. Leurs liens relatifs (`../formpilot/`, `../indeform/`) supposent deux répertoires voisins sur le site MOWD.

## Périmètre déjà disponible

- Gestion des clients et de leur tarif horaire HT.
- Convention propre à chaque organisme : nom reconnu dans l’agenda et référence module obligatoire ou facultative.
- Création, modification et annulation d’interventions.
- Informations métier complètes : organisme, groupe, référence module optionnelle et intitulé du module.
- Calcul de la durée à partir de l’heure de début et de fin.
- Séparation des interventions planifiées, confirmées, annulées et non facturables.
- Agenda hebdomadaire intégré : création directe depuis un créneau, avec date et horaires préremplis.
- État « À valider » et validation groupée depuis le pilotage, prévu pour les futurs imports calendrier.
- Génération de préparations mensuelles, regroupées par client.
- Une ligne de préparation par intervention, avec une désignation figée au format `JJ/MM/AAAA - Organisme - Groupe - [Référence module] - Intitulé`.
- Protection contre la double facturation : une intervention ne peut appartenir qu’à une ligne de préparation.
- Connecteurs Google Agenda et Outlook avec OAuth, jetons chiffrés, import et publication séparés.
- Journal des synchronisations et arbitrage des divergences dans l’onglet **Connexions**.
- Export CSV et suivi des factures émises et payées, avec conservation du détail des prestations.

## Connecter Google Agenda

Form’Pilot se connecte à Google Agenda avec le flux OAuth 2.0 destiné aux applications Web. La connexion demande l’autorisation de lire et gérer les **événements** de l’agenda, sans jamais manipuler le mot de passe Google.

1. Dans [Google Cloud Console](https://console.cloud.google.com/), créez ou sélectionnez un projet et activez **Google Calendar API**.
2. Dans « Identifiants », créez un client OAuth 2.0 de type **Application Web**.
3. Ajoutez l’URI de redirection affichée dans **Connexions**. Avec la configuration locale fournie, utilisez `http://127.0.0.1:8000/connexions/google/callback`.
4. Copiez les valeurs dans votre fichier `.env` local :

```dotenv
GOOGLE_CALENDAR_CLIENT_ID=votre-client-id.apps.googleusercontent.com
GOOGLE_CALENDAR_CLIENT_SECRET=votre-client-secret
GOOGLE_CALENDAR_REDIRECT_URI="${APP_URL}/connexions/google/callback"
GOOGLE_CALENDAR_ID=primary
```

Si vous utilisez un autre agenda que l’agenda principal, renseignez son identifiant dans `GOOGLE_CALENDAR_ID`. L’écran **Connexions** affiche l’URI effective à déclarer dans Google Cloud.

## Connecter Outlook

1. Dans Microsoft Entra, enregistrez une application de type **Web** pour les comptes que vous souhaitez connecter.
2. Ajoutez les autorisations **déléguées** Microsoft Graph `User.Read` et `Calendars.ReadWrite`.
3. Enregistrez l’URI de redirection et créez un secret client. Pour `http://127.0.0.1` dans Microsoft Entra, déclarez l’URI Web via le manifeste. Vous pouvez également utiliser `http://localhost:8000/connexions/outlook/callback` et ouvrir l’application à la même adresse `localhost:8000` pour que le navigateur retrouve la session OAuth. [Règles Microsoft sur les redirections locales](https://learn.microsoft.com/en-us/entra/identity-platform/reply-url#localhost-exceptions)
4. Renseignez les variables locales et ouvrez **Connexions**.

```dotenv
OUTLOOK_CALENDAR_CLIENT_ID=votre-client-id
OUTLOOK_CALENDAR_CLIENT_SECRET=votre-secret-client
OUTLOOK_CALENDAR_TENANT=common
OUTLOOK_CALENDAR_REDIRECT_URI="http://127.0.0.1:8000/connexions/outlook/callback"
OUTLOOK_CALENDAR_ID=primary
```

Utilisez `common` si l’inscription autorise les comptes personnels et professionnels. Pour une inscription réservée à votre organisation, renseignez son identifiant de tenant.

## Importer, publier et traiter les conflits

- Sélectionnez une période dans **Connexions** et cliquez sur **Importer**. Les événements horodatés dont le titre correspond à `Organisme - Groupe - [Référence module] - Intitulé` arrivent **À valider**. Les journées entières et les interventions sur plusieurs dates sont ignorées.
- Les titres courts sont aussi acceptés : `Organisme - Groupe Intitulé` (le premier mot après le tiret devient le groupe) et `Organisme` seul (intitulé « Formation »). L’organisme doit correspondre exactement au nom agenda d’un client actif. Une intervention sans groupe, ou sans référence quand l’organisme l’exige, arrive **À compléter** : elle ne peut pas être confirmée, donc ni facturée ni publiée, tant qu’elle n’est pas complétée. Ce qui est complété dans Form’Pilot est conservé aux imports suivants.
- Cliquez sur **Importer et publier** pour envoyer les interventions locales éligibles de cette période. Les modifications et retraits côté agenda concernent les événements publiés par Form’Pilot. Les événements importés d’un agenda restent en lecture seule côté fournisseur.
- Sur la fiche d’une intervention, le bloc **Publication** indique son état (À publier, Publiée, Modification à publier, Conflit, Non publiée…) et permet de **Publier** cette seule intervention, de la **Retirer de l’agenda** (l’intervention reste prévue dans Form’Pilot) ou de choisir **Ne pas publier**. Une intervention retirée ou exclue est ignorée par **Importer et publier** jusqu’à ce qu’elle soit publiée depuis sa fiche. Le planning et l’agenda intégré affichent le même état.
- Consultez **Conflits à examiner** quand les versions divergent. Vous pouvez garder les données de Form’Pilot ou reprendre les données de l’agenda. Une intervention avec un conflit ouvert est exclue de la préparation. Lorsqu’elle figure déjà dans une préparation, le signalement peut être classé et les lignes restent figées.
- Pour activer l’import horaire, cochez l’option par agenda et lancez le planificateur local avec `php artisan schedule:work`. L’import couvre le mois précédent, le mois en cours et les deux mois suivants. La publication se déclenche depuis l’écran **Connexions**.

## Exporter et suivre les factures

Ouvrez une préparation et choisissez **Exporter en CSV**. Le fichier utilise UTF-8 et un séparateur point-virgule. Chaque ligne contient une intervention avec sa désignation datée, le groupe, la référence, les horaires, le lieu et les montants HT.

Après l’émission dans votre outil de facturation, enregistrez le numéro externe et la date dans Form’Pilot, puis renseignez la date du règlement. Le registre se filtre par mois, client et état. Une prestation ajoutée après l’émission fait l’objet d’une nouvelle préparation. Le fichier CSV sert au transfert des données.

Le projet utilise SQLite pour démarrer rapidement. Il pourra être basculé vers MySQL ou PostgreSQL sans modifier le modèle métier.

Les essais sur les comptes Google et Microsoft réels nécessitent les identifiants OAuth et le consentement dans les deux consoles. Pour l’installation sur un hébergement de développement, consultez le [guide de déploiement](docs/deploiement-dev.md).
