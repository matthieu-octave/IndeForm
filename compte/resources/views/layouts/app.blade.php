<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Tableau de bord') · Indé’Form</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}?v={{ @filemtime(public_path('favicon.svg')) }}" type="image/svg+xml">
    <x-indeform::styles />
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ @filemtime(public_path('css/app.css')) }}">
    {{-- Jauge de robustesse : s’accroche seule aux champs « nouveau mot de passe », sans effet ailleurs. --}}
    <script src="{{ asset('js/password-strength.js') }}?v={{ @filemtime(public_path('js/password-strength.js')) }}" defer></script>
</head>
<body>
<x-indeform::header
    module="compte"
    :home="route('home')"
    :user="auth()->user()?->name"
    :account-url="auth()->check() ? route('account.show') : null"
    :logout-url="auth()->check() ? route('logout') : null"
>
    @auth
        @if (auth()->user()->hasVerifiedEmail())
            <a href="{{ route('home') }}" @class(['is-active' => request()->routeIs('home')])>Tableau de bord</a>
            <a href="{{ route('account.show') }}" @class(['is-active' => request()->routeIs('account.*')])>Mon compte</a>
            @php($feedbackUnread = \App\Models\Feedback::where('user_id', auth()->id())->where('unread_by_user', true)->count())
            <a href="{{ route('feedback.index') }}" @class(['is-active' => request()->routeIs('feedback.*')])>Retours bêta
                @if ($feedbackUnread)<span class="nav-count" title="Nouvelles réponses">{{ $feedbackUnread }}</span>@endif
            </a>
        @endif
    @endauth
    <x-slot:menu>
        @if (auth()->user()?->is_admin)
            <li><a class="if-menu-link" href="{{ url('/admin') }}">Administration</a></li>
        @endif
    </x-slot:menu>
</x-indeform::header>
<main @class(['page', 'page-auth' => request()->routeIs('login', 'register', 'password.request', 'password.reset', 'invitation.*', 'verification.notice', 'passport.authorizations.*')])>
    @if (session('status'))
        <div class="flash">{{ session('status') }}</div>
    @endif
    @if ($errors->any() && ! request()->routeIs('login', 'register', 'password.*', 'invitation.*'))
        <div class="flash error-box" role="alert">
            <strong>Impossible d’enregistrer :</strong>
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    @yield('content')
</main>
<x-indeform::footer module="compte" :publisher="config('compte.publisher.trade_name')">
    <a href="{{ route('legal.notice') }}">Mentions légales</a>
    <a href="{{ route('legal.privacy') }}">Confidentialité</a>
    <x-datadog::choix />
</x-indeform::footer>
<x-datadog::rum />
</body>
</html>
