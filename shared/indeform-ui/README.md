# Indé’Form UI : charte graphique commune

Paquet Laravel local, partagé par tous les modules de la suite (Compte, Form’Studio, puis Form’Stats et Form’Quali).
Il reprend la charte de Form’Pilot : anthracite `#171a17`, orange `#f19224`, vert `#0a9650`, fond crème `#faf9f5`,
police Century Gothic (repli Avenir Next, Inter).

## Contenu

| Élément | Rôle |
| --- | --- |
| `resources/css/indeform.css` | Feuille de styles commune : jetons, en-tête, menus, boutons, formulaires, pastilles, pied de page |
| `resources/css/indeform-filament.css` | Habillage des consoles Filament (`/admin`) |
| `resources/js/indeform.js` | Fermeture des menus de l’en-tête (clic extérieur, Échap) |
| `<x-indeform::header>` | En-tête : logo du module, navigation, sélecteur de modules, menu utilisateur (Mon compte, retour au portail, déconnexion) |
| `<x-indeform::brand>`, `<x-indeform::mark>` | Logo du module (carré orange aux initiales) |
| `<x-indeform::switcher>` | Sélecteur de modules seul |
| `<x-indeform::footer>` | Pied de page « iF Indé’Form » |
| `config/indeform-ui.php` | Liste des modules (nom, initiales, URL, disponible ou « bientôt ») |

## Brancher un nouveau module

1. Dans le `composer.json` du module :

   ```json
   "repositories": [{ "type": "path", "url": "../shared/indeform-ui" }],
   "require": { "mowd/indeform-ui": "*" }
   ```

   et, dans `scripts.post-autoload-dump`, ajouter
   `"@php artisan vendor:publish --tag=indeform-assets --force --ansi"` : la feuille de styles est recopiée dans
   `public/vendor/indeform/` à chaque `composer install` (donc à chaque déploiement).
2. `composer update mowd/indeform-ui`
3. Dans le gabarit :

   ```blade
   <link rel="stylesheet" href="{{ asset('vendor/indeform/indeform.css') }}">
   <link rel="stylesheet" href="{{ asset('css/app.css') }}">  {{-- styles propres au module --}}
   …
   <x-indeform::header module="stats" :home="route('home')" :user="auth()->user()?->name"
       :account-url="…" :logout-url="auth()->check() ? route('logout') : null">
       <a href="…" class="is-active">Tableau de bord</a>
   </x-indeform::header>
   <main class="page">…</main>
   <x-indeform::footer module="stats" />
   ```
4. Quand le module ouvre : dans `config/indeform-ui.php`, renseigner son `url` (ou la variable `INDEFORM_<MODULE>_URL`) **et** passer `available` à `true`. Sans URL, le sélecteur le laisse en « Bientôt ».

## Règles

- On modifie **uniquement** les fichiers de ce dossier ; `public/vendor/indeform/` est une copie (non versionnée).
- Pas de ressource externe ni de script en ligne : tout est servi par l’application (CSP `default-src 'self'`).
- Les classes suivent celles de Form’Pilot (`site-header`, `brand`, `brand-mark`, `app-footer`…) pour rester compatibles.
- Form’Pilot n’est pas dans ce dépôt : voir `docs/charte-indeform-pilot.md` pour lui ajouter le sélecteur de modules.
