<?php

namespace Mowd\IndeformUi;

use Filament\Panel;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\HtmlString;

/**
 * Applique la charte Indé’Form à un panneau Filament :
 * couleurs, logo, feuille d’habillage et sélecteur de modules dans la barre du haut.
 *
 *     return IndeformFilament::apply($panel->id('admin')->path('admin'), module: 'compte');
 */
class IndeformFilament
{
    public static function apply(Panel $panel, string $module = 'compte'): Panel
    {
        return $panel
            ->colors([
                'primary' => Color::hex('#f19224'),
                'success' => Color::hex('#0a9650'),
                'danger' => Color::hex('#aa3544'),
                'warning' => Color::hex('#a4600b'),
                'gray' => Color::Stone,
            ])
            // Mode sombre : bascule Clair / Sombre / Système dans le menu utilisateur (Système par défaut).
            ->darkMode(true)
            ->brandName('Indé’Form · Administration')
            ->brandLogo(fn () => view('indeform::filament.logo'))
            ->brandLogoHeight('2.625rem')
            ->favicon(asset('favicon.svg').'?v='.@filemtime(public_path('favicon.svg')))
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => new HtmlString(
                '<link rel="stylesheet" href="'.e(Suite::asset('indeform-core.css')).'">'
                .'<link rel="stylesheet" href="'.e(Suite::asset('indeform-filament.css')).'">'
            ))
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_BEFORE, fn () => view('indeform::filament.switcher', ['module' => $module]));
    }
}
