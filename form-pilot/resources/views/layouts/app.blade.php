<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Form’Pilot · Indé’Form' }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}?v={{ @filemtime(public_path('favicon.svg')) }}" type="image/svg+xml">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
</head>
<body class="app-layout">
    <header class="site-header">
        <a class="brand" href="{{ route('dashboard') }}" aria-label="Form’Pilot, une solution Indé’Form">
            <span class="brand-mark" aria-hidden="true"><b>F</b><i>P</i></span>
            <span class="brand-copy">
                <span class="brand-product">Form<span>’</span>Pilot</span>
                <span class="brand-solution">une solution Indé’Form</span>
            </span>
        </a>
        @auth
        <button class="nav-toggle" type="button" aria-controls="main-nav" aria-expanded="false" aria-label="Ouvrir le menu">
            <span class="nav-toggle-bars" aria-hidden="true"><span></span><span></span><span></span></span>
            <span class="nav-toggle-label">Menu</span>
        </button>
        <nav id="main-nav" class="main-nav" aria-label="Navigation principale">
            <a class="{{ request()->routeIs('dashboard') ? 'is-active' : '' }}" href="{{ route('dashboard') }}">Pilotage</a>
            <a class="{{ request()->routeIs('agenda.*') ? 'is-active' : '' }}" href="{{ route('agenda.index') }}">Agenda</a>
            <a class="{{ request()->routeIs('interventions.*') ? 'is-active' : '' }}" href="{{ route('interventions.index') }}">Interventions</a>
            <a class="{{ request()->routeIs('clients.*') ? 'is-active' : '' }}" href="{{ route('clients.index') }}">Clients</a>
            <a class="{{ request()->routeIs('invoices.*') ? 'is-active' : '' }}" href="{{ route('invoices.index') }}">Facturation</a>
            <a class="{{ request()->routeIs('connections*') ? 'is-active' : '' }}" href="{{ route('connections') }}">Connexions</a>
            <a class="{{ request()->routeIs('business.*') ? 'is-active' : '' }}" href="{{ route('business.edit') }}">Entreprise</a>
            @if (\App\Support\Indeform::enabled())
                <a href="{{ session('indeform.account_url', \App\Support\Indeform::accountUrl()) }}">Mon compte</a>
                <a class="nav-feedback" href="{{ \App\Support\Indeform::feedbackUrl(request()->fullUrl()) }}" target="_blank" rel="noopener" title="Signaler un bug, proposer une idée (s’ouvre dans un nouvel onglet)">Signaler un problème</a>
            @endif
            <form method="POST" action="{{ route('logout') }}" class="logout-form">
                @csrf
                <button type="submit">Déconnexion</button>
            </form>
        </nav>
        @endauth
    </header>

    <main @class(['page-shell', 'page-auth' => request()->routeIs('login', 'indeform.unavailable')])>
        @if (session('success'))
            <div class="notice notice-success" role="status">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="notice notice-error" role="alert">{{ session('error') }}</div>
        @endif

        @yield('content')
    </main>
    <footer class="app-footer">
        <div class="app-footer-inner">
            <a class="app-footer-brand" href="https://mowd.fr/indeform/">
                <span class="brand-mark brand-mark-sm" aria-hidden="true"><b>i</b><i>F</i></span>
                <strong>Indé<span>’</span>Form</strong>
            </a>
            <p>Form’Pilot, le copilote des indépendants de la formation.</p>
            <div class="app-footer-links">
                <a href="{{ route('legal.notice') }}">Mentions légales</a>
                <a href="{{ route('legal.privacy') }}">Confidentialité</a>
                <x-datadog::choix />
            </div>
        </div>
    </footer>
    <script>
        (() => {
            const header = document.querySelector('.site-header');
            const toggle = header?.querySelector('.nav-toggle');
            if (!toggle) return;
            const setOpen = (open) => {
                header.classList.toggle('is-nav-open', open);
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                toggle.setAttribute('aria-label', open ? 'Fermer le menu' : 'Ouvrir le menu');
            };
            toggle.addEventListener('click', () => setOpen(!header.classList.contains('is-nav-open')));
            document.addEventListener('keydown', (event) => { if (event.key === 'Escape') setOpen(false); });
            window.matchMedia('(min-width: 1101px)').addEventListener('change', (event) => { if (event.matches) setOpen(false); });
        })();
    </script>
    @stack('scripts')
    <x-datadog::rum />
</body>
</html>
