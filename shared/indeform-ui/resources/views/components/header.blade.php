@props([
    'module' => 'compte',
    'home' => null,
    'user' => null,
    'accountUrl' => null,
    'logoutUrl' => null,
    'solution' => null,
])
{{--
    En-tête commun de la suite Indé’Form.
    - $slot : liens de navigation propres au module (<a href="…" class="is-active">…</a>)
    - $menu (slot nommé, facultatif) : liens supplémentaires du menu utilisateur
    - $user : nom affiché ; sans lui, ni sélecteur de modules ni menu utilisateur (pages publiques)
--}}
<header {{ $attributes->class(['site-header']) }}>
    <x-indeform::brand :module="$module" :href="$home" :solution="$solution" />
    @if ($slot->isNotEmpty())
        <nav aria-label="Navigation principale">{{ $slot }}</nav>
    @endif
    @if ($user)
        <div class="if-tools">
            <x-indeform::switcher :module="$module" />
            <details class="if-menu if-user" data-if-menu>
                <summary aria-label="Menu du compte">
                    <span class="if-avatar" aria-hidden="true">{{ \Illuminate\Support\Str::of($user)->explode(' ')->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->join('') }}</span>
                    <span class="if-user-name">{{ $user }}</span>
                </summary>
                <div class="if-menu-panel">
                    <p class="if-menu-title">{{ $user }}</p>
                    <ul>
                        @if ($accountUrl)
                            <li><a class="if-menu-link" href="{{ $accountUrl }}">Mon compte</a></li>
                        @endif
                        {{ $menu ?? '' }}
                        @if ($module !== 'compte')
                            <li><a class="if-menu-link" href="{{ \Mowd\IndeformUi\Suite::portalUrl() }}">Retour au portail Indé’Form</a></li>
                        @endif
                        @if ($logoutUrl)
                            <li class="if-menu-sep" role="separator"></li>
                            <li>
                                <form method="post" action="{{ $logoutUrl }}">@csrf
                                    <button type="submit" class="if-menu-link">Se déconnecter</button>
                                </form>
                            </li>
                        @endif
                    </ul>
                </div>
            </details>
        </div>
        <script>
            /* Ferme les menus de l’en-tête au clic extérieur ou avec Échap. */
            (function () {
                if (window.__ifMenus) return; window.__ifMenus = true;
                var close = function (except) { document.querySelectorAll('[data-if-menu][open]').forEach(function (d) { if (d !== except) d.removeAttribute('open'); }); };
                document.addEventListener('click', function (e) { close(e.target.closest('[data-if-menu]')); });
                document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(null); });
            })();
        </script>
    @endif
</header>
