<?php

namespace Mowd\IndeformDatadog;

/** État de la supervision et réglages dérivés. */
class Datadog
{
    public static function logsEnabled(): bool
    {
        return (bool) config('datadog.api_key');
    }

    public static function rumEnabled(): bool
    {
        return config('datadog.rum.application_id') && config('datadog.rum.client_token');
    }

    public static function enabled(): bool
    {
        return self::logsEnabled() || self::rumEnabled();
    }

    /** Origine du script de mesure, à autoriser dans script-src. */
    public static function scriptOrigin(): string
    {
        return 'https://www.datadoghq-browser-agent.com';
    }

    /** Directives CSP avec les origines Datadog, ou la CSP inchangée si la mesure est inactive. */
    public static function csp(string $policy): string
    {
        if (! self::rumEnabled()) {
            return $policy;
        }

        return str_replace("script-src 'self'", "script-src 'self' ".self::scriptOrigin(), $policy)
            ."; connect-src 'self' https://browser-intake-".config('datadog.site');
    }

    /** Modèle d'adresse de la page (« interventions/{intervention} ») : ni identifiant, ni jeton, ni recherche. */
    public static function viewName(): string
    {
        return '/'.ltrim(request()->route()?->uri() ?? 'inconnue', '/');
    }
}
