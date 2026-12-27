{{-- Lien de pied de page : revoir son choix, aussi simplement qu'on l'a donné. --}}
@if (\Mowd\IndeformDatadog\Datadog::rumEnabled())
    <a href="#dd-consentement" data-dd-choix>Mesure d’audience</a>
@endif
