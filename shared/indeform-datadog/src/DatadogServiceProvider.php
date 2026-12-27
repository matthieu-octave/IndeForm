<?php

namespace Mowd\IndeformDatadog;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

/**
 * Supervision Datadog de la suite (voir docs/datadog.md).
 *
 * - Erreurs serveur : un gestionnaire s'ajoute au canal de journal par défaut, sans toucher à LOG_STACK.
 * - Navigateur : <x-datadog::rum> (bandeau et mesure) et <x-datadog::choix> (lien pour changer d'avis).
 */
class DatadogServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/datadog.php', 'datadog');

        $channel = 'logging.channels.'.config('logging.default');
        if (is_array(config($channel))) {
            // config:cache enregistre ce réglage : ne pas l'ajouter une seconde fois.
            $taps = (array) config($channel.'.tap', []);
            config([$channel.'.tap' => array_values(array_unique([...$taps, SendErrorsToDatadog::class]))]);
        }
    }

    public function boot(): void
    {
        Blade::anonymousComponentPath(__DIR__.'/../resources/views/components', 'datadog');
    }
}
