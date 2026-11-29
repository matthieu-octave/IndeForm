<?php

namespace App\Services;

use App\Models\Client;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class CalendarEventTitleParser
{
    /**
     * Analyse le format : Organisme - Groupe - [Référence module] - Intitulé.
     *
     * @param  Collection<int, Client>  $clients
     * @return array{client: Client, group_name: string, module_reference: ?string, title: string}|null
     */
    public function parse(string $calendarTitle, Collection $clients): ?array
    {
        $parts = collect(preg_split('/\s+[-–—]\s+/u', trim($calendarTitle)) ?: []);

        if ($parts->count() < 3) {
            return null;
        }

        $matches = $clients->filter(function (Client $client) use ($parts) {
            return Str::lower($client->calendar_display_name) === Str::lower($parts->first());
        });

        if ($matches->count() !== 1 || blank($parts->get(1))) {
            return null;
        }

        $client = $matches->first();
        $remainingParts = $parts->slice(2)->values();
        $moduleReference = null;

        if ($remainingParts->count() >= 2 && $this->looksLikeModuleReference($remainingParts->first())) {
            $moduleReference = $remainingParts->shift();
        } elseif (preg_match('/^(\S+)\s+(.+)$/u', $remainingParts->first(), $match) && $this->looksLikeModuleReference($match[1])) {
            $moduleReference = $match[1];
            $remainingParts[0] = $match[2];
        } elseif ($client->module_reference_required && $remainingParts->count() >= 2 && preg_match('/^\S+$/u', $remainingParts->first())) {
            $moduleReference = $remainingParts->shift();
        }

        $title = $remainingParts->implode(' - ');

        if (blank($title) || ($client->module_reference_required && blank($moduleReference))
            || Str::length($parts->get(1)) > 120 || Str::length($moduleReference ?? '') > 120 || Str::length($title) > 255) {
            return null;
        }

        return [
            'client' => $client,
            'group_name' => $parts->get(1),
            'module_reference' => $moduleReference,
            'title' => $title,
        ];
    }

    private function looksLikeModuleReference(string $value): bool
    {
        return (bool) preg_match('/^(?=.*\d)[A-Z0-9]+(?:-[A-Z0-9]+)+$/i', $value);
    }
}
