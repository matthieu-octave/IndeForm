@props(['module' => 'compte', 'publisher' => null])
@php($m = \Mowd\IndeformUi\Suite::module($module))
{{-- Pied de page commun. $slot : liens (mentions légales, confidentialité…). --}}
<footer {{ $attributes->class(['app-footer']) }}>
    <div class="app-footer-inner">
        <a class="app-footer-brand" href="{{ \Mowd\IndeformUi\Suite::portalUrl() }}">
            <x-indeform::mark module="compte" size="sm" />
            <strong>Indé<span>’</span>Form</strong>
        </a>
        <p>{{ $module === 'compte' ? 'La suite des indépendants de la formation' : $m['name'].', une solution Indé’Form' }}@if ($publisher) · {{ $publisher }}@endif</p>
        @if ($slot->isNotEmpty())
            <nav class="app-footer-links" aria-label="Informations légales">{{ $slot }}</nav>
        @endif
    </div>
</footer>
