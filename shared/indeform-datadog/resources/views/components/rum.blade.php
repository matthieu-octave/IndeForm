{{--
    Mesure navigateur Datadog (RUM), à placer juste avant </body>.
    Le script Datadog n'est chargé qu'après un accord explicite ; sans accord, aucun échange avec Datadog.
    Le choix est gardé 6 mois dans le navigateur, puis redemandé.
--}}
@use('Mowd\IndeformDatadog\Datadog')
@if (Datadog::rumEnabled())
<style>
    .dd-consent { position: fixed; z-index: 1000; right: 16px; bottom: 16px; left: 16px; max-width: 440px; margin-left: auto; padding: 16px 18px; border: 1px solid #cfd6e4; border-radius: 12px; background: #fff; color: #1d2540; box-shadow: 0 10px 30px rgb(20 30 60 / .18); font-size: 15px; line-height: 1.45; }
    .dd-consent[hidden] { display: none; }
    .dd-consent p { margin: 0 0 12px; }
    .dd-consent a { color: inherit; text-decoration: underline; }
    .dd-consent div { display: flex; gap: 10px; }
    .dd-consent button { flex: 1; min-height: 44px; padding: 8px 12px; border: 1px solid #1d2540; border-radius: 8px; background: #fff; color: #1d2540; font: inherit; font-weight: 600; cursor: pointer; }
    .dd-consent button:hover, .dd-consent button:focus-visible { background: #eef1f8; }
    @media print { .dd-consent { display: none; } }
</style>
<section class="dd-consent" id="dd-consentement" aria-label="Mesure d’audience" tabindex="-1" hidden>
    <p>Acceptez-vous une mesure des temps de chargement, des erreurs et des pages visitées, pour améliorer le service ?
        Rien n’est mesuré sans votre accord. <a href="{{ route('legal.privacy') }}">En savoir plus</a></p>
    <div>
        <button type="button" data-dd-reponse="non">Refuser</button>
        <button type="button" data-dd-reponse="oui">Accepter</button>
    </div>
</section>
<script>
(() => {
    const KEY = 'indeform.mesure';
    const SIX_MONTHS = 182 * 24 * 3600 * 1000;
    const VIEW = @js(Datadog::viewName());
    const banner = document.getElementById('dd-consentement');

    const read = () => {
        try {
            const saved = JSON.parse(localStorage.getItem(KEY));
            return saved && Date.now() - saved.le < SIX_MONTHS ? saved.choix : null;
        } catch { return null; }
    };
    const save = (choix) => { try { localStorage.setItem(KEY, JSON.stringify({ choix, le: Date.now() })); } catch {} };

    // Les adresses contiennent des identifiants, des recherches et parfois des jetons : seul le modèle de route part.
    const page = location.origin + VIEW;
    const cleanUrl = (value) => {
        try {
            const url = new URL(value, location.href);
            if (url.origin !== location.origin) return url.origin;
            return url.pathname === location.pathname ? page : url.origin + '/[page]';
        } catch { return '[adresse]'; }
    };
    const cleanText = (value) => String(value)
        .replace(/https?:\/\/[^\s"'<>()]+/gi, (match) => {
            const position = match.match(/(:\d+){1,2}$/)?.[0] ?? '';
            return cleanUrl(position ? match.slice(0, -position.length) : match) + position;
        })
        .replace(/[^\s@"'<>:=(),;]+@[^\s@"'<>:=(),;]+/g, '[e-mail]');

    const beforeSend = (event) => {
        event.view.url = page;
        event.view.name = VIEW;
        if (event.view.referrer) event.view.referrer = cleanUrl(event.view.referrer);
        const lcp = event.view.performance?.lcp;
        if (lcp?.resource_url) lcp.resource_url = cleanUrl(lcp.resource_url);
        if (event.resource?.url) event.resource.url = cleanUrl(event.resource.url);
        if (event.error) {
            event.error.message = cleanText(event.error.message);
            if (event.error.stack) event.error.stack = cleanText(event.error.stack);
            if (event.error.resource?.url) event.error.resource.url = cleanUrl(event.error.resource.url);
        }
        return true;
    };

    let script = null;
    let stopped = false;

    const start = () => {
        if (script) return;
        script = document.createElement('script');
        script.async = true;
        script.src = @js(Datadog::scriptOrigin().'/eu1/v6/datadog-rum-slim.js');
        // L'accord a pu être retiré pendant le chargement du script.
        script.onload = () => stopped || window.DD_RUM?.init({
            applicationId: @js(config('datadog.rum.application_id')),
            clientToken: @js(config('datadog.rum.client_token')),
            site: @js(config('datadog.site')),
            service: @js(config('datadog.service')),
            env: @js(config('datadog.env')),
            version: @js(config('datadog.version')) ?? undefined,
            sessionSampleRate: @js(config('datadog.rum.sample_rate')),
            sessionReplaySampleRate: 0,
            telemetrySampleRate: 0,
            trackAnonymousUser: false,
            trackUserInteractions: true,
            trackResources: false,
            trackLongTasks: false,
            defaultPrivacyLevel: 'mask',
            enablePrivacyForActionName: true,
            beforeSend,
        });
        document.head.append(script);
    };
    // Arrêt définitif pour cette page : le SDK ne sait pas reprendre sa session une fois son cookie effacé.
    // Un accord redonné prend donc effet à la page suivante.
    const stop = () => {
        if (script) {
            stopped = true;
            window.DD_RUM?.setTrackingConsent('not-granted');
            window.DD_RUM?.stopSession();
        }
        document.cookie = '_dd_s=; Max-Age=0; path=/';
    };

    const show = () => { banner.hidden = false; };
    document.querySelectorAll('[data-dd-choix]').forEach((link) => link.addEventListener('click', (event) => {
        event.preventDefault();
        show();
        banner.focus();
    }));
    banner.addEventListener('click', (event) => {
        const choix = event.target.closest('[data-dd-reponse]')?.dataset.ddReponse;
        if (!choix) return;
        save(choix);
        banner.hidden = true;
        if (choix === 'oui') start();
        else stop();
    });

    const choix = read();
    if (choix === 'oui') start();
    else if (choix === null) show();

    // Un retrait vaut pour tous les onglets, y compris une page restaurée par le bouton « Retour ».
    const sync = () => {
        const choix = read();
        banner.hidden = choix !== null;
        if (choix !== 'oui') stop();
    };
    window.addEventListener('storage', (event) => { if (event.key === KEY || event.key === null) sync(); });
    window.addEventListener('pageshow', (event) => { if (event.persisted) sync(); });
})();
</script>
@endif
