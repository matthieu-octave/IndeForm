# Indé’Form et Form’Pilot — dossier de reprise du projet

> **Réorganisation du 29/11/2026 (après rédaction).** Form’Pilot a rejoint le dépôt `IndeForm`, à côté de `compte/`, `form-studio/` et `shared/`. Les chemins de ce document sont à lire ainsi : l’application est dans `form-pilot/` (par exemple `form-pilot/routes/web.php`), les landings dans `sites/formpilot/` et `sites/indeform/`, les scripts du journal dans `journal/outils/`. Le classeur Excel reste local (non versionné, dépôt public). Form’Studio a déjà du code (voir `form-studio/`), contrairement à ce qu’indique la section 2. Le README de Form’Pilot a été aligné sur l’isolation par compte. Sur le poste, le dépôt est cloné dans `H:\Indé'Form`.

**État au 29 novembre 2026.** Form’Pilot est une application Laravel de planification des interventions et de préparation de facturation pour les formateurs indépendants. Le flux manuel, le registre de facturation, l’export CSV et l’isolation par compte sont implémentés. La version avec isolation est déployée sur l’instance de développement. Les connecteurs Google Agenda et Outlook sont codés et testés localement avec des réponses simulées. La priorité est de valider le parcours complet avec de vrais agendas, puis le transfert vers le facturier utilisé.

## 1. Utilisateur, besoin et périmètre

Le porteur du projet est autoentrepreneur et intervient principalement comme formateur prestataire pour des organismes de formation. Il travaille avec PHP, JavaScript, HTML, CSS, Laravel et Git. Le produit vise aussi d’autres formateurs indépendants, freelances et dirigeants de petites structures de formation.

Chaque mois, le formateur doit retrouver ses interventions, identifier l’organisme et le groupe, totaliser les heures facturables, puis préparer le détail à transmettre au facturier. Les interventions peuvent durer une journée, une demi-journée ou moins. Le parcours cible est le suivant.

1. Saisir une intervention dans Form’Pilot ou la récupérer depuis un agenda connecté.
2. Associer l’organisme, le groupe et le module, puis vérifier les horaires et la durée.
3. Valider les interventions importées.
4. Générer les préparations du mois, regroupées par organisme.
5. Exporter une ligne par intervention vers l’outil de facturation externe.
6. Consigner dans Form’Pilot l’émission de la facture externe et son règlement.

Form’Pilot prépare les données et suit les factures externes. L’émission, la numérotation officielle et l’envoi relèvent du facturier. Le CSV générique est disponible. La compatibilité avec le parcours actuel Crédit Mutuel/HBS et l’éventuelle disponibilité d’un format d’import ou d’une API Épithète restent à vérifier. La piste de connexion bancaire est suspendue jusqu’à reprise explicite.

## 2. Positionnement et gamme Indé’Form

**Indé’Form** est le nom de la solution globale. **Form’Pilot** est l’application opérationnelle, avec l’accroche « Form’Pilot, le copilote des indépendants de la formation ». Le projet s’appelait initialement IndéGest.

| Produit | Rôle convenu | État |
|---|---|---|
| Form’Pilot | Planning, interventions, clients, préparation et suivi de facturation, gestion administrative | Application disponible en développement |
| Form’Connect | Centralisation des connexions externes, à commencer par les agendas | Nom et rôle validés. Les deux connecteurs existants se trouvent actuellement dans Form’Pilot |
| Form’Stats | Suivi annuel, analyses de l’activité et récapitulatifs pour préparer l’URSSAF | Nom et rôle validés. Module à développer |
| Form’Studio | Préparation et réutilisation des supports et déroulés de formation | Nom validé. Périmètre détaillé de la V1 proposé, à confirmer |

Export, Mission et Dossier sont rattachés à **Form’Pilot**. L’export CSV existe. L’étendue des futurs écrans de mission et de dossier reste à cadrer.

La V1 proposée de Form’Studio comprend une bibliothèque de modules, des séances ordonnables, des étapes avec durées et consignes, des liens et pièces jointes, la duplication pour adapter un cours à un autre groupe, des notes post-séance et une vue d’animation imprimable. Le lien depuis une intervention Form’Pilot vers sa fiche pédagogique est une évolution envisagée.

### Identité et pages publiques

- La palette reprend le vert et l’orange des deux logos MOWD fournis. Les couleurs principales du CSS de l’application sont le vert #0A9650 et l’orange #F19224, associés à des fonds clairs et une navigation sombre. La typographie pourra évoluer.
- L’interface a été renommée et ses espacements harmonisés, notamment entre les panneaux d’Interventions. Le pied de page de l’application reprend celui de la landing Form’Pilot. Le menu s’appelle **Facturation**.
- Deux pages HTML/CSS autonomes ont été produites dans `public/formpilot/` et `public/indeform/`. La page Form’Pilot contient des appels à l’action entre ses sections, dont « Découvrir la vision Indé’Form » et un bouton d’en-tête vers Indé’Form. La page Indé’Form renvoie vers Form’Pilot.
- Les pages sont prêtes à intégrer au site MOWD. Leur publication sur le site vitrine n’a pas été établie dans ce dossier. Les liens relatifs supposent des répertoires voisins. Le lien du pied de page de l’application cible `https://mowd.fr/indeform/`.

## 3. Règles métier à conserver

### Titres, horaires et validation

Le titre d’un événement suit la convention `Organisme - Groupe - [Référence module] - Intitulé`. Exemple simple : `MEWO - CDWFS - Framework FE`. Exemple avec référence : `MEWO - EADL - BC01-UA03 Architecture Hexagonale`. Le parseur accepte aussi la référence identifiable séparée par un tiret. L’organisme est recherché dans les clients actifs du compte, via le nom utilisé dans l’agenda. En cas d’ambiguïté, l’événement est ignoré. Le champ « référence module obligatoire » se règle par client, par exemple pour MEWO.

Le calcul de durée part des heures de début et de fin. L’import actuel traite les interventions horaires sur la même date, dans le fuseau de l’application. Les événements sur journée entière, sur plusieurs dates ou aux intitulés non reconnus sont ignorés. Le fuseau par défaut est Europe/Paris. Les événements reconnus sont créés avec le statut **À valider**. Une fenêtre s’affiche sur le tableau de bord lorsqu’il y a des interventions à valider et permet la confirmation en lot.

L’import lit les événements du fournisseur. La publication depuis Form’Pilot est une action distincte qui peut créer des événements et mettre à jour ou annuler ceux que Form’Pilot a lui-même publiés. Les conflits figurent dans **Connexions** et leur résolution est manuelle. Une intervention avec un conflit ouvert est exclue des nouvelles préparations.

### Préparation et export

- Regrouper les préparations par compte, organisme et mois. N’inclure que les interventions confirmées, facturables, sans conflit ouvert et sans ligne de facturation déjà créée.
- Maintenir une ligne par intervention et empêcher les doublons. Conserver les données de planning, la durée, le tarif HT et le montant. La durée est stockée en minutes et les montants en centimes.
- Ajouter la date dans la désignation. L’implémentation actuelle donne par exemple `03/11/2026 - MEWO - EADL - BC01-UA03 - Architecture Hexagonale`. L’exemple initial donné par le porteur omettait le nom de l’organisme, et une consigne ultérieure l’incluait. Le code actuel conserve la date et l’organisme. Vérifier le format exact lors de la recette avec le facturier.
- Compléter la préparation ouverte si de nouvelles interventions deviennent éligibles. Après émission, les nouvelles prestations sont ajoutées à une nouvelle préparation. Les lignes existantes et les informations de facturation figées sont conservées.
- Le registre affiche toutes les préparations par défaut, avec filtres par mois, client et état. Chaque ligne client propose « Voir les factures ». Les états de suivi sont brouillon, émise et payée.

## 4. Fonctionnalités livrées et niveau de vérification

| Domaine | Livré | Vérification ou suite |
|---|---|---|
| Clients | Création, modification, état actif, coordonnées, tarif horaire HT, nom agenda et règle de référence | Développé et couvert localement |
| Interventions et agenda | Saisie et modification, durée calculée, filtres temporels, états, agenda hebdomadaire, création depuis une case avec horaires préremplis, validation des imports | Développé et couvert localement |
| Pilotage | Heures du mois, CA estimé à partir des interventions confirmées et facturables, prochaines interventions, dernières préparations et validations | Développé. Les indicateurs annuels et de CA encaissé restent à construire |
| Facturation | Préparations mensuelles, registre global, export CSV UTF-8 au séparateur point-virgule, coordonnées de l’émetteur et du client, numéro de facture externe, dates d’émission et d’encaissement | Développé et testé. Transfert avec le facturier réel à valider |
| Google et Outlook | OAuth, renouvellement et chiffrement des jetons, import, publication explicite, conflits, journal des synchronisations, option d’import horaire | Code et tests locaux présents. Configuration, consentement et essais sur comptes réels à établir |
| Comptes et confidentialité | Connexion, déconnexion, profil d’entreprise par compte, périmètre utilisateur en lecture et écriture, contrôle de propriété sur les accès directs, clés étrangères de cohérence | Migration déployée. Deux comptes fictifs vérifiés localement dans les deux sens |
| Provisionnement | Commande de création du premier compte et de réinitialisation du compte existant | Inscription publique, invitation de comptes supplémentaires et récupération autonome à construire si ouverture |

Les tests locaux ont été relancés le 29 novembre 2026. **22 tests et 244 assertions passent.** Les tests à deux comptes couvrent les pages métier, les accès aux fiches, les exports, la séparation des profils d’entreprise et des connexions, et le rattachement des événements au bon client. Les connexions réelles à Google et Microsoft restent un point de recette distinct.

## 5. Chronologie des décisions et livraisons

| Période | Travail réalisé ou décision |
|---|---|
| 27–28 octobre | Cadrage du besoin. Abandon de Sticklight au profit d’un projet local. Choix de Laravel avec SQLite. Premier parcours manuel clients → interventions → brouillons. Registre global des factures, filtres et accès depuis les clients. |
| 20–21 novembre | Plan de développement. Positionnement comme préparation de facturation vers un outil externe. Objectifs de suivi de CA et récapitulatif URSSAF. |
| 22 novembre | Choix Indé’Form et Form’Pilot, identité inspirée de MOWD, harmonisation de l’interface, deux landings reliées et appels à l’action. |
| 24 novembre | Convention de titre, références par client, agenda intégré, validation des imports et connecteur Google. La demande évolue vers une publication sortante explicite pour les interventions planifiées. |
| 27 novembre | Consolidation des quatre produits de la gamme. Proposition fonctionnelle de Form’Studio V1. |
| 28 novembre | Développement complémentaire Outlook, profil d’entreprise, CSV, suivi de facturation et synchronisation. Renommage local en Indé’Form. Déploiement PlanetHoster/N0C, raccordement HTTPS, dépannage de la connexion, pied de page harmonisé et menu Facturation. |
| 29 novembre | Journal Excel rétrospectif révisé pour inclure le temps utilisateur identifiable. Audit révélant la portée mono-compte initiale, puis mise en place du cloisonnement, vérification à deux comptes et redéploiement. |

## 6. État technique et environnement

- **Dossier de travail Windows** : `H:\Indé'Form`. L’ancien chemin était `H:\IndéGest`. L’installation historique est locale et indépendante de Sticklight.
- **Socle** : Laravel 12, PHP 8.2 ou supérieur, Blade, CSS statique, SQLite, Composer et PHPUnit. Les pages actives utilisent les styles publics. Un build Vite ne fait pas partie de la procédure de déploiement actuelle.
- **Local** : l’URL utilisée avec le serveur Laravel est `http://127.0.0.1:8000`. La migration locale a rattaché au compte du porteur 1 client, 1 intervention, 1 facture et sa ligne. Le compte local a été créé pour ce rattachement, car la base contenait des données mais aucun utilisateur.
- **Développement hébergé** : PlanetHoster/N0C, sur [pilot-indeform.mowd.fr](https://pilot-indeform.mowd.fr). Application et SQLite résident hors de la racine web. Le point d’entrée public N0C charge Laravel. Le site a répondu en HTTPS, la page de connexion et le contrôle de disponibilité ont renvoyé 200, et l’agenda sans session a redirigé vers la connexion.
- **Migration hébergée** : code et base sauvegardés avant déploiement. Le compte propriétaire existait déjà. La base hébergée ne contenait aucune ligne métier à réattribuer au moment de la migration. Les bases locale et hébergée sont distinctes. La migration refuse d’attribuer un historique si le propriétaire n’est pas identifiable. Un retour au schéma mono-compte nécessite une restauration coordonnée du code et de la base sauvegardés.
- **Documentation et versionnement** : lors du relevé, le dossier Git local n’avait ni commit ni distant configuré. Le README conserve une mention historique du mode mono-compte. Le code, la migration et les tests décrivent l’état multi-compte. Le guide de déploiement détaille la procédure de mise à jour.

### Fichiers à lire pour reprendre

| Fichier ou dossier | Utilité |
|---|---|
| `routes/web.php` et `app/Http/Controllers/` | Parcours authentifiés, filtres, validations, opérations métier |
| `app/Models/Concerns/BelongsToUser.php` et `database/migrations/2026_11_29_000000_isolate_user_data.php` | Périmètre utilisateur, rattachement de l’historique et contraintes d’intégrité |
| `app/Services/CalendarEventTitleParser.php`, `CalendarImportService.php`, `CalendarSyncService.php`, `CalendarProviderApi.php` | Reconnaissance des titres, rapprochement, import, publication et conflits |
| `app/Services/GoogleCalendarOAuthService.php` et `OutlookCalendarOAuthService.php` | Autorisation et renouvellement OAuth |
| `app/Services/InvoiceDraftService.php` et `InvoiceExport.php` | Génération mensuelle, anti-doublon, figement des lignes et CSV |
| `tests/Feature/UserIsolationTest.php`, `CalendarSyncTest.php`, `BillingWorkflowTest.php` | Vérifications à deux comptes, synchronisation simulée et facturation |
| `README.md` et `docs/deploiement-dev.md` | Démarrage, configuration OAuth et mise à jour de l’hébergement |
| `public/formpilot/` et `public/indeform/` | Pages de présentation autonomes |
| `AGENTS.md` | Consignes pour poursuivre le journal de temps |

## 7. Plan de développement après le déploiement

### Priorité 1 — Recette avec des agendas réels

1. Terminer la configuration Google Cloud, les URI de retour et le consentement sur un agenda de test. Valider OAuth, le renouvellement, le premier import et le second passage sans doublon. Les chemins de retour sont `/connexions/google/callback` et `/connexions/outlook/callback` sur le domaine ou l’adresse locale de l’instance concernée.
2. Reproduire la recette avec Outlook sur Microsoft Entra et Microsoft Graph. Vérifier les types de comptes visés et la redirection de la bonne instance.
3. Tester le cas d’un client qui exige une référence, d’un cours court, d’un événement annulé et d’un conflit. Vérifier la création dans l’agenda intégré puis la publication du seul périmètre voulu.
4. Confirmer le fonctionnement du planificateur sur l’hébergeur si l’import horaire est activé. Le code prévoit un import du mois précédent aux deux mois suivants. Une tâche cron réelle et son exécution sont à vérifier.
5. Évaluer la sélection de plusieurs calendriers, la gestion de plusieurs alias et une file des événements sans correspondance. L’implémentation actuelle utilise un calendrier configuré par fournisseur et compte, un nom agenda par client et ignore les titres non reconnus.

### Priorité 2 — Valider un mois de facturation réel

1. Faire le parcours agenda → validation → préparation mensuelle → CSV → facture externe → suivi du paiement sur un mois représentatif.
2. Confirmer les colonnes, le format de la désignation et la façon dont le CSV est utilisé dans le facturier. Étudier un format ciblé ou une intégration directe seulement après confirmation du mécanisme officiel disponible.
3. Arbitrer le suivi d’export. Les états actuels sont brouillon, émise et payée. Un état « exporté », des dates d’export et un historique de réexport relèvent d’une évolution éventuelle.
4. Compléter le tableau de bord selon les besoins de pilotage. Distinguer interventions planifiées, montants prêts à facturer, factures émises et encaissements, avec vues par période et client.

### Priorité 3 — Préparer une bêta et les modules Indé’Form

1. Pour ouvrir à d’autres formateurs, cadrer la création contrôlée des comptes, la récupération des accès et la gestion du cycle de vie des données. Étendre la recette à plusieurs comptes de test sur un environnement dédié.
2. Aligner le README sur l’isolation par compte et mettre en place le dépôt et le processus de livraison si leur absence se confirme au moment de la reprise.
3. Définir le périmètre Mission et Dossier dans Form’Pilot. Décider quand les connecteurs existants devront devenir un service commun Form’Connect.
4. Cadrer Form’Stats pour le suivi annuel et les récapitulatifs URSSAF à reporter manuellement. Valider le périmètre pédagogique de Form’Studio avant développement.
5. Intégrer les deux landings au site MOWD et vérifier leurs liens définitifs si la publication est demandée.

## 8. Journal de travail et reprise par une autre IA

Un classeur Excel local suit les tâches sur le modèle du journal Esprit Musique. Utiliser la version **Journal des tâches - Form’Pilot - vérifié.xlsx**. Les premières durées ont été reconstruites à partir du fil, puis complétées par **environ 1 h 28 de temps utilisateur estimé** pour les consignes, réponses, arbitrages et essais observables. La durée des réglages Google effectués hors du fil reste à renseigner. Le cumul était d’environ **4 h 20** après le chantier d’isolation, avant la rédaction de ce document. Ce chiffre inclut la tenue du journal et des estimations. Le taux horaire du classeur sert à calculer une valorisation indicative. Ajouter une ligne par tâche réalisée dans Codex et distinguer les durées mesurées, reconstituées, estimées ou déclarées.

**Consigne de reprise prête à transmettre**

> Utilise ce dossier comme contexte de reprise de Form’Pilot et de la gamme Indé’Form. Vérifie les points qui ont pu évoluer dans le dossier Laravel avant d’intervenir. Préserve l’isolation par compte, la ligne de facturation par intervention et la distinction entre préparation dans Form’Pilot et émission dans le facturier externe. Commence par le premier point de recette encore ouvert. Indique quels résultats ont été vérifiés avec des données de test et lesquels ont été confirmés avec un service réel.
