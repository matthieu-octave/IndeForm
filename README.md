# Indé’Form

Solution pour les formateurs indépendants, éditée par MOWD.

| Dossier | Contenu |
|---|---|
| `compte/` | Compte Indé’Form : comptes, espaces de travail, connexion unique (socle de la suite) |
| `form-pilot/` | **Form’Pilot** : planning, interventions, préparation et suivi de facturation (Laravel). Instance de développement : pilot-indeform.mowd.fr. Contient pour l’instant les connecteurs Google Agenda et Outlook destinés à Form’Connect. |
| `form-studio/` | **Form’Studio** : préparer et réutiliser ses cours |
| `shared/indeform-ui/` | Charte graphique commune (styles, en-tête, sélecteur de modules) |
| `shared/indeform-datadog/` | Supervision Datadog, inactive sans clé (voir `docs/datadog.md`) |
| `sites/formpilot/`, `sites/indeform/` | Landings HTML/CSS autonomes, à publier sur mowd.fr |
| `docs/` | Spécifications, décisions et dossiers de reprise (`reprise-form-pilot-2026-11-29.md` pour Form’Pilot) |
| `journal/outils/` | Scripts du journal des tâches. Le classeur Excel reste local (voir `AGENTS.md`) |

Form’Connect et Form’Stats n’ont pas encore de dossier : ils seront créés au démarrage de leur développement (`form-connect/`, `form-stats/`).

Chaque application s’installe depuis son propre dossier (`composer install`, `.env`, `php artisan migrate`). Voir le README de chacune.

Sur le poste de développement, le dépôt est cloné dans `H:\Indé'Form`. Les noms de dossiers internes restent techniques (sans accent ni apostrophe) ; dans PowerShell, mettez le chemin racine entre guillemets doubles (`cd "H:\Indé'Form\form-pilot"`).
