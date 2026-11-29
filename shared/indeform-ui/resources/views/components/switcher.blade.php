@props(['module' => null])
{{-- Sélecteur de modules : un <details> natif, sans dépendance (fonctionne avec la CSP « self »). --}}
<details class="if-menu if-switcher" data-if-menu>
    <summary aria-label="Changer de module">
        <svg class="if-icon" viewBox="0 0 20 20" aria-hidden="true"><rect x="2" y="2" width="6" height="6" rx="1.5"/><rect x="12" y="2" width="6" height="6" rx="1.5"/><rect x="2" y="12" width="6" height="6" rx="1.5"/><rect x="12" y="12" width="6" height="6" rx="1.5"/></svg>
        <span>Modules</span>
    </summary>
    <div class="if-menu-panel if-switcher-panel">
        <p class="if-menu-title">Suite Indé’Form</p>
        <ul>
            @foreach (\Mowd\IndeformUi\Suite::modules() as $code => $m)
                @php($current = $code === $module)
                <li>
                    @if ($m['available'] && $m['url'])
                        <a @class(['if-switcher-item', 'is-current' => $current]) href="{{ rtrim($m['url'], '/') }}/" @if ($current) aria-current="page" @endif>
                    @else
                        <span class="if-switcher-item is-soon">
                    @endif
                        <x-indeform::mark :module="$code" size="sm" />
                        <span class="if-switcher-copy">
                            <strong>{{ $m['label'] ?? $m['name'] }}</strong>
                            <small>{{ $m['tagline'] }}</small>
                        </span>
                        @if ($current)
                            <span class="badge badge-current">Ici</span>
                        @elseif (! $m['available'] || ! $m['url'])
                            <span class="badge badge-soon">Bientôt</span>
                        @endif
                    @if ($m['available'] && $m['url'])
                        </a>
                    @else
                        </span>
                    @endif
                </li>
                @if ($code === 'compte')
                    <li class="if-menu-sep" role="separator"></li>
                @endif
            @endforeach
        </ul>
    </div>
</details>
