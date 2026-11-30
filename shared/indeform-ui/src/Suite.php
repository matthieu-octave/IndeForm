<?php

namespace Mowd\IndeformUi;

/**
 * Lecture de la liste des modules de la suite (config/indeform-ui.php).
 */
class Suite
{
    /** @return array<string, array{name: string, initials: array{0: string, 1: string}, url: ?string, tagline: string, available: bool}> */
    public static function modules(): array
    {
        return config('indeform-ui.modules', []);
    }

    /** @return array{name: string, initials: array{0: string, 1: string}, url: ?string, tagline: string, available: bool} */
    public static function module(string $code): array
    {
        return self::modules()[$code] ?? [
            'name' => 'Indé’Form', 'initials' => ['i', 'F'], 'url' => self::portalUrl(), 'tagline' => '', 'available' => true,
        ];
    }

    public static function portalUrl(): string
    {
        return rtrim((string) (self::modules()['compte']['url'] ?? '/'), '/').'/';
    }

    /**
     * Découpe « Form’Studio » en ["Form", "Studio"] pour colorer l’apostrophe.
     *
     * @return array{0: string, 1: ?string}
     */
    /** URL d’un fichier publié dans public/vendor/indeform, versionnée par sa date de modification. */
    public static function asset(string $file): string
    {
        return asset('vendor/indeform/'.$file).'?v='.(@filemtime(public_path('vendor/indeform/'.$file)) ?: '0');
    }

    public static function splitName(string $name): array
    {
        $parts = explode('’', $name, 2);

        return [$parts[0], $parts[1] ?? null];
    }
}
