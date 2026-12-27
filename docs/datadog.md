# Supervision Datadog

Le paquet `shared/indeform-datadog` sert aux trois applications. **Sans clé, rien n'est envoyé** et les pages ne changent pas.
Organisation Datadog : site européen, <https://app.datadoghq.eu>.

| Ce qui est suivi | Activation | Où regarder |
|---|---|---|
| Erreurs du serveur | `DD_API_KEY` dans le `.env` de l'application | Logs, `service:indeform-*` |
| Mesure navigateur (RUM), après accord du visiteur | `DD_RUM_APPLICATION_ID` et `DD_RUM_CLIENT_TOKEN` dans le `.env` | Digital Experience, application « IndeForm » |
| Résultats des tests | secret GitHub `DD_API_KEY` | Software Delivery > Test Optimization |

Services : `indeform-compte`, `indeform-form-pilot`, `indeform-form-studio`.

## Mise en route

1. **Clés** : Datadog > Organization Settings > API Keys. Créer deux clés, `indeform-serveur` et `indeform-ci`, pour pouvoir en révoquer une sans couper l'autre. Ne jamais les mettre dans le dépôt, qui est public.
2. **Tests** : enregistrer la clé `indeform-ci` dans le secret `DD_API_KEY` (<https://github.com/matthieu-octave/IndeForm/settings/secrets/actions/new>).
3. **Erreurs du serveur** : dans le `.env` de chaque application sur PlanetHoster, puis `php artisan config:cache` :
   ```
   DD_API_KEY=<clé indeform-serveur>
   DD_ENV=production
   ```
   Test : `php artisan tinker --execute="Log::error('Test Datadog')"`. L'erreur apparaît dans Logs en moins d'une minute.
   Sinon, chercher « Datadog : » dans le journal d'erreurs de PHP : un envoi refusé (`HTTP 403` = clé invalide) ou impossible y est signalé.
4. **Mesure navigateur** : seulement après les vérifications ci-dessous.
   ```
   DD_RUM_APPLICATION_ID=bd8e2409-4fc9-444d-941c-8be81c901f82
   DD_RUM_CLIENT_TOKEN=pubacca106e3ff1aca5ba58e20f3eb82107
   ```
   Ces deux valeurs sont publiques : elles sont visibles dans la page. Puis `php artisan config:cache`.

Sur Vercel, définir les mêmes variables dans le projet.

## Avant d'activer en production

- Accepter l'accord de sous-traitance (DPA) de Datadog et ajouter Datadog au registre des traitements et à la liste des sous-traitants.
- Relire la section « Supervision technique » des pages Confidentialité. Elle s'affiche automatiquement selon ce qui est actif.
- Vérifier la durée de conservation de l'offre Datadog. Les pages annoncent 30 jours au plus (`retention_days` dans `shared/indeform-datadog/config/datadog.php`).
- Dans l'application RUM, désactiver la collecte de l'adresse IP et de la géolocalisation si elles ne servent pas.

## Ce qui part, et ce qui ne part pas

**Erreurs du serveur** : classe de l'erreur, fichier et ligne, pile d'appels sans arguments, modèle de route (`/interventions/{intervention}`). Jamais l'identité, l'adresse IP ni les données du formulaire.
Le message n'est transmis que pour les erreurs de PHP et les erreurs HTTP. Il est retiré pour les autres exceptions : Google, Outlook et la base y recopient des données. Le détail reste dans `storage/logs`.
Les e-mails, adresses web, adresses IPv4, jetons et longs nombres sont masqués dans les messages écrits par nos soins. Un nom de personne ne serait pas reconnu : **ne pas écrire de donnée personnelle dans un `Log::error()`**.
Limite connue : une page arrêtée par manque de mémoire PHP n'est pas signalée à Datadog.
Seules les clés de contexte `provider` et `type` sont transmises (`Redactor::CONTEXT`).

**Mesure navigateur** : aucun échange avec Datadog avant l'accord. Pas d'enregistrement de session (Session Replay), texte des clics masqué, adresses remplacées par le modèle de route. Le choix est gardé 6 mois, par application, et se modifie avec le lien « Mesure d’audience » en bas de page. La console d'administration n'est pas mesurée.

## Réglages facultatifs

- `DD_LOG_LEVEL=warning` : envoyer aussi les avertissements (`error` par défaut).
- `DD_RUM_SAMPLE_RATE=20` : ne mesurer que 20 % des sessions acceptées.
- `DD_VERSION` : version affichée dans Datadog.

## Tout couper

Vider les variables `DD_API_KEY` et `DD_RUM_*`, puis `php artisan config:cache`.
