<?php

namespace Mowd\IndeformUi;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

/**
 * Charte graphique commune Indé’Form.
 *
 * - Composants Blade : <x-indeform::header>, <x-indeform::brand>, <x-indeform::switcher>, <x-indeform::footer>
 * - En-tête des e-mails : resources/views/mail/html/header.blade.php (monogramme du module)
 * - Feuille de styles : publiée dans public/vendor/indeform/indeform.css (tag « indeform-assets »),
 *   automatiquement à chaque `composer install` (voir scripts post-autoload-dump des applications).
 */
class IndeformUiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/indeform-ui.php', 'indeform-ui');
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'indeform');
        Blade::anonymousComponentPath(__DIR__.'/../resources/views/components', 'indeform');

        $this->publishes([
            __DIR__.'/../resources/css/indeform-core.css' => public_path('vendor/indeform/indeform-core.css'),
            __DIR__.'/../resources/css/indeform.css' => public_path('vendor/indeform/indeform.css'),
            __DIR__.'/../resources/css/indeform-filament.css' => public_path('vendor/indeform/indeform-filament.css'),
            __DIR__.'/../resources/js/indeform.js' => public_path('vendor/indeform/indeform.js'),
            __DIR__.'/../resources/img/mail' => public_path('vendor/indeform/mail'),
        ], 'indeform-assets');

        // En-tête des e-mails aux couleurs de la suite (monogramme + nom du module).
        config(['mail.markdown.paths' => array_values(array_unique(array_merge(
            [__DIR__.'/../resources/views/mail'],
            (array) config('mail.markdown.paths', []),
        )))]);

        $this->publishes([
            __DIR__.'/../config/indeform-ui.php' => config_path('indeform-ui.php'),
        ], 'indeform-config');
    }
}
