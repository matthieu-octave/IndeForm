<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Modules') · Form’Studio</title>
    <link rel="stylesheet" href="{{ asset('vendor/indeform/indeform.css') }}?v={{ @filemtime(public_path('vendor/indeform/indeform.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ @filemtime(public_path('css/app.css')) }}">
</head>
<body>
<x-indeform::header
    class="no-print"
    module="studio"
    :home="route('modules.index')"
    :user="auth()->user()?->name"
    :account-url="auth()->check() ? route('account.show') : null"
    :logout-url="auth()->check() ? route('logout') : null"
>
    @auth
        <a href="{{ route('modules.index') }}" @class(['is-active' => request()->routeIs('modules.*', 'sessions.*')])>Bibliothèque</a>
        <a href="{{ route('templates.index') }}" @class(['is-active' => request()->routeIs('templates.*')])>Modèles de séance</a>
    @endauth
</x-indeform::header>
<main class="page">
    @if (session('status'))
        <div class="flash no-print">{{ session('status') }}</div>
    @endif
    @if ($errors->any() && ! request()->routeIs('login', 'register', 'modules.create', 'modules.edit'))
        <div class="flash error-box no-print" role="alert">
            <strong>Impossible d’enregistrer :</strong>
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    @yield('content')
</main>
<x-indeform::footer class="no-print" module="studio" :publisher="config('studio.publisher.trade_name')">
    <a href="{{ route('legal.notice') }}">Mentions légales</a>
    <a href="{{ route('legal.privacy') }}">Confidentialité</a>
</x-indeform::footer>
</body>
</html>
