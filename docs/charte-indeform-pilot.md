# Form’Pilot : ajouter le sélecteur de modules Indé’Form

Fiche à transmettre à ChatGPT (le code de Form’Pilot n’est pas dans ce dépôt).
Objectif : que Form’Pilot ait le même en-tête que le Compte Indé’Form et Form’Studio, avec un bouton
« Modules » pour passer d’un module à l’autre et un menu utilisateur qui ramène au portail.

La charte de la suite **est** celle de Form’Pilot : rien d’autre ne change dans Pilot (couleurs, police, logo).
La référence complète est dans `shared/indeform-ui/` du dépôt IndeForm.

## 1. Gabarit (en-tête des pages connectées)

Dans `<header class="site-header">`, après la balise `<nav>…</nav>` existante, ajouter (Blade) :

```blade
@auth
<div class="if-tools">
    <details class="if-menu if-switcher" data-if-menu>
        <summary aria-label="Changer de module">
            <svg class="if-icon" viewBox="0 0 20 20" aria-hidden="true"><rect x="2" y="2" width="6" height="6" rx="1.5"/><rect x="12" y="2" width="6" height="6" rx="1.5"/><rect x="2" y="12" width="6" height="6" rx="1.5"/><rect x="12" y="12" width="6" height="6" rx="1.5"/></svg>
            <span>Modules</span>
        </summary>
        <div class="if-menu-panel if-switcher-panel">
            <p class="if-menu-title">Suite Indé’Form</p>
            <ul>
                <li><a class="if-switcher-item" href="https://compte-indeform.mowd.fr/">
                    <span class="brand-mark brand-mark-sm" aria-hidden="true"><b>i</b><i>F</i></span>
                    <span class="if-switcher-copy"><strong>Portail Indé’Form</strong><small>Votre compte et vos modules</small></span></a></li>
                <li class="if-menu-sep" role="separator"></li>
                <li><a class="if-switcher-item is-current" href="https://pilot-indeform.mowd.fr/" aria-current="page">
                    <span class="brand-mark brand-mark-sm" aria-hidden="true"><b>F</b><i>P</i></span>
                    <span class="if-switcher-copy"><strong>Form’Pilot</strong><small>Missions, planning et facturation</small></span>
                    <span class="badge badge-current">Ici</span></a></li>
                <li><a class="if-switcher-item" href="https://studio-indeform.mowd.fr/">
                    <span class="brand-mark brand-mark-sm" aria-hidden="true"><b>F</b><i>S</i></span>
                    <span class="if-switcher-copy"><strong>Form’Studio</strong><small>Préparation des formations</small></span></a></li>
                <li><span class="if-switcher-item is-soon">
                    <span class="brand-mark brand-mark-sm" aria-hidden="true"><b>F</b><i class="is-long">St</i></span>
                    <span class="if-switcher-copy"><strong>Form’Stats</strong><small>Chiffre d’affaires et URSSAF</small></span>
                    <span class="badge badge-soon">Bientôt</span></span></li>
                <li><span class="if-switcher-item is-soon">
                    <span class="brand-mark brand-mark-sm" aria-hidden="true"><b>F</b><i>Q</i></span>
                    <span class="if-switcher-copy"><strong>Form’Quali</strong><small>Émargement et Qualiopi</small></span>
                    <span class="badge badge-soon">Bientôt</span></span></li>
                <li><span class="if-switcher-item is-soon">
                    <span class="brand-mark brand-mark-sm" aria-hidden="true"><b>F</b><i>C</i></span>
                    <span class="if-switcher-copy"><strong>Form’Connect</strong><small>Agendas et outils externes</small></span>
                    <span class="badge badge-soon">Bientôt</span></span></li>
            </ul>
        </div>
    </details>

    <details class="if-menu if-user" data-if-menu>
        <summary aria-label="Menu du compte">
            <span class="if-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
            <span class="if-user-name">{{ auth()->user()->name }}</span>
        </summary>
        <div class="if-menu-panel">
            <p class="if-menu-title">{{ auth()->user()->name }}</p>
            <ul>
                <li><a class="if-menu-link" href="https://compte-indeform.mowd.fr/compte">Mon compte</a></li>
                <li><a class="if-menu-link" href="https://compte-indeform.mowd.fr/">Retour au portail Indé’Form</a></li>
                <li class="if-menu-sep" role="separator"></li>
                <li><form method="post" action="{{ route('logout') }}">@csrf
                    <button type="submit" class="if-menu-link">Se déconnecter</button></form></li>
            </ul>
        </div>
    </details>
</div>
<script>
    (function () {
        var close = function (except) { document.querySelectorAll('[data-if-menu][open]').forEach(function (d) { if (d !== except) d.removeAttribute('open'); }); };
        document.addEventListener('click', function (e) { close(e.target.closest('[data-if-menu]')); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(null); });
    })();
</script>
@endauth
```

- Remplacer le bouton « Se déconnecter » actuel de la barre (`.logout-form`) par ce menu utilisateur.
- Adapter `route('logout')` au nom de la route de déconnexion de Pilot. Tant que le Compte Indé’Form (SSO) n’est pas
  branché, « Mon compte » peut pointer vers la page de compte de Pilot.
- Pas de ressource externe : compatible avec une CSP `default-src 'self'` (le petit script est en ligne).

## 2. Feuille de styles (à ajouter à la fin de `public/css/app.css`)

Les classes `site-header`, `brand`, `brand-mark` existent déjà dans Pilot. Ajouter :

```css
/* Indé’Form · sélecteur de modules et menu utilisateur (source : shared/indeform-ui/resources/css/indeform-core.css) */
.site-header nav { flex: 1 1 auto; min-width: 0; }
.brand-mark i.is-long { right: 6px; font-size: 15px; letter-spacing: -.06em; }
.brand-mark-sm { flex-basis: 32px; width: 32px; height: 32px; border-radius: 9px; }
.brand-mark-sm b { top: 4px; left: 6px; font-size: 17px; }
.brand-mark-sm i { right: 5px; bottom: 4px; font-size: 15px; }
.brand-mark-sm i.is-long { font-size: 11px; right: 4px; }
.brand-mark-sm::after { width: 20px; height: 4px; bottom: 8px; right: -5px; }
/* Outils à droite : sélecteur de modules et menu utilisateur */
.if-tools { display: flex; align-items: center; gap: 8px; margin-left: auto; }
.if-menu { position: relative; }
.if-menu > summary { display: flex; align-items: center; gap: 8px; min-height: 40px; padding: 0 12px; border: 1px solid rgb(255 255 255 / 14%); border-radius: 10px; color: #e6ebe6; font-size: 14px; font-weight: 650; cursor: pointer; list-style: none; user-select: none; }
.if-menu > summary::-webkit-details-marker { display: none; }
.if-menu > summary:hover, .if-menu[open] > summary { background: rgb(255 255 255 / 8%); color: #fff; }
.if-icon { width: 16px; height: 16px; fill: var(--orange); }
.if-avatar { display: grid; place-items: center; width: 28px; height: 28px; border-radius: 50%; background: var(--green); color: #fff; font-size: 11px; font-weight: 800; letter-spacing: .02em; }
.if-user > summary { padding-left: 6px; }
.if-user-name { max-width: 160px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.if-menu-panel { position: absolute; right: 0; top: calc(100% + 10px); width: 300px; padding: 8px; background: var(--surface); color: var(--ink); border: 1px solid var(--line); border-radius: var(--radius); box-shadow: 0 22px 60px rgb(21 29 22 / 22%); }
.if-user .if-menu-panel { width: 250px; }
.if-menu-panel ul { list-style: none; margin: 0; padding: 0; display: grid; gap: 2px; }
.if-menu-title { margin: 4px 8px 8px; color: var(--muted); font-size: 11px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.if-menu-sep { height: 1px; margin: 6px 4px; background: var(--line); }
.if-menu-link { display: block; width: 100%; padding: 9px 10px; border: 0; border-radius: 8px; background: none; color: var(--ink); font: inherit; font-size: 14px; font-weight: 650; text-align: left; text-decoration: none; cursor: pointer; }
.if-menu-link:hover { background: var(--slate); color: var(--ink); }
.if-menu-panel form { margin: 0; }
.if-switcher-item { display: flex; align-items: center; gap: 11px; padding: 8px; border-radius: 9px; color: var(--ink); text-decoration: none; }
a.if-switcher-item:hover { background: var(--slate); color: var(--ink); }
.if-switcher-item.is-current { background: var(--mint); }
.if-switcher-item.is-soon { opacity: .55; }
.if-switcher-item.is-soon .brand-mark { filter: grayscale(1); }
.if-switcher-copy { display: grid; flex: 1; min-width: 0; line-height: 1.25; }
.if-switcher-copy strong { font-size: 14px; }
.if-switcher-copy small { font-size: 12px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
@media (max-width: 900px) {
    .if-user-name, .if-switcher > summary span { display: none; }
    .if-menu > summary { padding: 0 9px; }
}
@media (max-width: 520px) {
    .if-menu-panel { position: fixed; left: 12px; right: 12px; top: 64px; width: auto; }
}
```

## 3. À vérifier

- Le bouton « Modules » s’ouvre et se ferme (clic extérieur, touche Échap).
- « Form’Studio » ouvre https://studio-indeform.mowd.fr/ et « Portail Indé’Form » https://compte-indeform.mowd.fr/.
- Sur téléphone, seuls les icônes « Modules » et l’avatar restent dans la barre.
- Quand un module ouvre (Stats, Quali, Connect), remplacer son `<span class="if-switcher-item is-soon">` par un lien.
