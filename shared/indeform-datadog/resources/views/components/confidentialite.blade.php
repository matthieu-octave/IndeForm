{{-- Section des pages Confidentialité. Affichée seulement si la supervision est active, pour que le texte reste exact. --}}
@use('Mowd\IndeformDatadog\Datadog')
@if (Datadog::enabled())
    <h2>Supervision technique (Datadog)</h2>
    <p>Pour repérer et corriger les problèmes, l’éditeur utilise Datadog, un sous-traitant américain. Les données sont envoyées à son site européen et conservées {{ config('datadog.retention_days') }} jours au plus.</p>
    <ul>
        @if (Datadog::logsEnabled())
            <li><strong>Erreurs du serveur</strong> : type d’erreur, emplacement dans le code, page concernée (sans identifiant) et date.
                Les données saisies, votre identité et votre adresse IP n’y sont pas jointes. Base légale : l’intérêt légitime de l’éditeur à assurer le bon fonctionnement du service.</li>
        @endif
        @if (Datadog::rumEnabled())
            <li><strong>Mesure dans le navigateur</strong>, uniquement si vous l’acceptez : temps de chargement, erreurs, pages visitées (sans identifiant), clics (sans le texte des boutons),
                type d’appareil et de navigateur, adresse IP lors de l’envoi. Base légale : votre consentement.
                Un cookie de session (<code>_dd_s</code>) est alors déposé. Votre choix est gardé six mois dans votre navigateur ; vous pouvez le modifier à tout moment avec le lien « Mesure d’audience » en bas de page.</li>
        @endif
    </ul>
@endif
