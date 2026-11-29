# Indé’Form

Solution pour les formateurs indépendants, éditée par MOWD.

| Dossier | Contenu |
|---|---|
| `form-pilot/` | **Form’Pilot** : planning, interventions, préparation et suivi de facturation (Laravel). Déployé en développement sur pilot-indeform.mowd.fr. Contient aussi, pour l’instant, les connecteurs Google Agenda et Outlook destinés à Form’Connect. |
| `form-studio/` | **Form’Studio** : préparer et réutiliser ses cours (Laravel, démarré le 27/11/2026). |
| `sites/formpilot/`, `sites/indeform/` | Landings HTML/CSS autonomes, à publier sur mowd.fr. |
| `docs/` | Dossier de reprise de référence (29/11/2026). `docs/archives/` garde les synthèses antérieures. |
| `journal/` | Journal des tâches (Excel) et ses scripts dans `journal/outils/`. Voir `AGENTS.md`. |
| `_sauvegardes/` | Archives locales, non versionnées. |

Form’Connect et Form’Stats n’ont pas encore de dossier : ils seront créés au démarrage de leur développement (`form-connect/`, `form-stats/`).

Les noms de dossiers sont techniques (sans accent ni apostrophe) pour éviter les problèmes en ligne de commande. Le dossier racine `H:\Indé’Form` contient une apostrophe : mettez son chemin entre guillemets doubles dans PowerShell (`cd "H:\Indé'Form\form-pilot"`).

Chaque application s’installe depuis son propre dossier (`composer install`, `.env`, `php artisan migrate`). Voir le README de chacune.
