@extends('layouts.app', ['title' => 'Politique de confidentialité · Form’Pilot'])

@section('content')
@php($p = config('formpilot.publisher'))
@php($h = config('formpilot.host'))
<article class="panel legal">
    <h1>Politique de confidentialité</h1>
    <p>Form’Pilot est un service de la solution Indé’Form qui aide les formateurs indépendants à planifier leurs interventions et à préparer leur facturation.
        Cette page explique quelles données il traite, pourquoi, et ce que vous pouvez en faire.</p>

    <h2>Responsable du traitement</h2>
    <p>{{ $p['name'] }} ({{ $p['trade_name'] }}), {{ $p['address'] }}. Contact : <a href="mailto:{{ $p['email'] }}">{{ $p['email'] }}</a>.</p>

    <h2>Données traitées et finalités</h2>
    <ul>
        <li><strong>Compte</strong> : nom et adresse e-mail. Pour vous identifier. Lorsque la connexion passe par le Compte Indé’Form, le mot de passe y est géré, et non dans Form’Pilot.</li>
        <li><strong>Activité</strong> : vos clients (organismes, coordonnées, tarif), vos interventions (dates, horaires, groupe, module, durée), vos préparations de facturation et leur suivi
            (numéro de facture externe, dates d’émission et d’encaissement), ainsi que les informations de votre entreprise (raison sociale, SIRET, adresse). Pour fournir le service.</li>
        <li><strong>Agenda connecté</strong>, si vous le reliez : voir la section suivante.</li>
        <li><strong>Données techniques</strong> : cookie de session et journaux techniques du serveur (adresse IP, date, page demandée) pour la sécurité.</li>
    </ul>
    <p>Base légale : l’exécution du contrat d’utilisation du service et, pour les journaux de sécurité, l’intérêt légitime de l’éditeur.</p>

    <h2>Google Agenda et Outlook</h2>
    <p>La connexion d’un agenda est facultative. Elle se fait depuis l’écran <strong>Connexions</strong>, et vous pouvez la retirer à tout moment au même endroit
        ou depuis votre compte Google (<a href="https://myaccount.google.com/permissions" rel="noopener">myaccount.google.com/permissions</a>) ou Microsoft.</p>
    <ul>
        <li><strong>Accès demandés</strong> : pour Google, l’accès aux événements de vos agendas (<code>calendar.events</code>) et votre adresse e-mail ;
            pour Microsoft, l’accès à vos calendriers (<code>Calendars.ReadWrite</code>) et à votre profil de base.</li>
        <li><strong>Ce que Form’Pilot lit</strong> : les événements de l’agenda choisi, sur la période importée. Seuls les événements dont le titre suit la convention
            « Organisme - Groupe - Intitulé » et correspond à l’un de vos clients sont enregistrés comme interventions (titre, date, horaires, identifiant de l’événement).
            Les autres événements sont ignorés et ne sont pas conservés.</li>
        <li><strong>Ce que Form’Pilot écrit</strong> : uniquement quand vous le demandez (« Publier », « Importer et publier »), il crée, met à jour ou retire dans votre agenda
            les événements de vos interventions. Il ne modifie jamais un événement qu’il n’a pas lui-même créé.</li>
        <li><strong>Jetons d’accès</strong> : stockés chiffrés sur le serveur, ils servent seulement à ces imports et publications, et sont effacés quand vous déconnectez l’agenda.</li>
    </ul>
    <p>L’utilisation et le transfert vers toute autre application des informations reçues des API Google respectent la
        <a href="https://developers.google.com/terms/api-services-user-data-policy" rel="noopener">Google API Services User Data Policy</a>, y compris les exigences de
        « Limited Use ». En particulier, les données de votre agenda ne servent qu’aux fonctions de Form’Pilot que vous utilisez. Elles ne sont ni vendues, ni utilisées à des fins
        publicitaires, ni transmises à des tiers, ni lues par une personne, sauf à votre demande expresse pour un support, pour la sécurité ou pour respecter la loi.
        Elles ne servent pas à entraîner des modèles d’intelligence artificielle.</p>

    <h2>Cookies</h2>
    <p>Form’Pilot n’utilise que des cookies strictement nécessaires à son fonctionnement{{ \Mowd\IndeformDatadog\Datadog::rumEnabled() ? ' sans votre accord' : '' }} (session et sécurité des formulaires).
        @if (\Mowd\IndeformDatadog\Datadog::rumEnabled()) Aucun cookie publicitaire. Un cookie de mesure s’y ajoute seulement si vous l’acceptez (voir « Supervision technique »).
        @else Aucun cookie publicitaire ni outil de mesure d’audience : aucun consentement n’est donc demandé. @endif</p>

    <x-datadog::confidentialite />

    <h2>Destinataires</h2>
    <p>Vos données ne sont ni vendues ni partagées. Seuls y accèdent l’éditeur, pour la maintenance, et l’hébergeur ({{ $h['name'] }}) en tant que sous-traitant technique{{ \Mowd\IndeformDatadog\Datadog::enabled() ? ', Datadog pour la supervision décrite ci-dessus' : '' }}.
        Le trafic transite par Cloudflare (protection et accélération du site). Chaque compte est isolé : un utilisateur ne voit jamais les données d’un autre.
        Quand vous l’exportez, le fichier CSV de facturation est téléchargé sur votre poste ; c’est vous qui le transmettez à votre outil de facturation.</p>

    <h2>Lieu d’hébergement</h2>
    <p>Vos données sont hébergées {{ $h['data_location'] }}, au sein de l’Union européenne. L’hébergeur est une société canadienne ; un éventuel accès de son support technique depuis le Canada
        est encadré par la décision d’adéquation de la Commission européenne, qui reconnaît au Canada un niveau de protection des données équivalent.</p>

    <h2>Durée de conservation</h2>
    <p>Vos données sont conservées tant que votre compte existe. À la fermeture du compte, elles sont effacées de l’application dans un délai d’un mois,
        puis disparaissent des sauvegardes au bout de {{ config('formpilot.backup.keep_days') }} jours. Les journaux techniques sont conservés au plus un an.</p>

    <h2>Vos droits</h2>
    <p>Vous disposez des droits d’accès, de rectification, d’effacement, de limitation, d’opposition et de portabilité. Vous pouvez modifier vos données directement dans Form’Pilot,
        exporter vos préparations de facturation en CSV, ou écrire à <a href="mailto:{{ $p['email'] }}">{{ $p['email'] }}</a> pour obtenir une copie complète ou la suppression de votre compte.
        Vous pouvez aussi adresser une réclamation à la CNIL (<a href="https://www.cnil.fr" rel="noopener">www.cnil.fr</a>).</p>

    <h2>Sécurité</h2>
    <p>Connexion chiffrée (HTTPS), mots de passe hachés, jetons d’agenda chiffrés, limitation des tentatives de connexion, isolement des données par compte et sauvegarde quotidienne de la base.</p>

    <p class="muted">Dernière mise à jour : 27 décembre 2026. Voir aussi les <a href="{{ route('legal.notice') }}">mentions légales</a>.</p>
</article>
@endsection
