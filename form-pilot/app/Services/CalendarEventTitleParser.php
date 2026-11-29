<?php

namespace App\Services;

use App\Models\Client;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class CalendarEventTitleParser
{
    public const DEFAULT_TITLE = 'Formation';

    /**
     * Analyse le format : Organisme - Groupe - [Référence module] - Intitulé.
     * Formats courts acceptés, à compléter avant confirmation :
     * « Organisme - Groupe Intitulé » (premier mot = groupe) et « Organisme » seul.
     * Une référence exigée par l'organisme mais absente reste vide : la confirmation la réclamera.
     *
     * @param  Collection<int, Client>  $clients
     * @return array{client: Client, group_name: ?string, module_reference: ?string, title: string}|null
     */
    public function parse(string $calendarTitle, Collection $clients): ?array
    {
        $parts = collect(preg_split('/\s+[-–—]\s+/u', trim($calendarTitle)) ?: [])->map(fn (string $part) => trim($part));

        $matches = $clients->filter(function (Client $client) use ($parts) {
            return Str::lower($client->calendar_display_name) === Str::lower($parts->first());
        });

        if ($matches->count() !== 1 || $parts->contains(fn (string $part) => blank($part))) {
            return null;
        }

        $client = $matches->first();
        $groupName = null;
        $moduleReference = null;
        $title = self::DEFAULT_TITLE;

        if ($parts->count() === 2) {
            [$groupName, $rest] = array_pad(preg_split('/\s+/u', $parts->get(1), 2), 2, null);
            $title = filled($rest) ? $rest : self::DEFAULT_TITLE;
        } elseif ($parts->count() >= 3) {
            $groupName = $parts->get(1);
            $remainingParts = $parts->slice(2)->values();

            if ($remainingParts->count() >= 2 && $this->looksLikeModuleReference($remainingParts->first())) {
                $moduleReference = $remainingParts->shift();
            } elseif (preg_match('/^(\S+)\s+(.+)$/u', $remainingParts->first(), $match) && $this->looksLikeModuleReference($match[1])) {
                $moduleReference = $match[1];
                $remainingParts[0] = $match[2];
            } elseif ($client->module_reference_required && $remainingParts->count() >= 2 && preg_match('/^\S+$/u', $remainingParts->first())) {
                $moduleReference = $remainingParts->shift();
            }

            $title = $remainingParts->implode(' - ');
        }

        if (blank($title) || Str::length($groupName ?? '') > 120 || Str::length($moduleReference ?? '') > 120 || Str::length($title) > 255) {
            return null;
        }

        return [
            'client' => $client,
            'group_name' => $groupName,
            'module_reference' => $moduleReference,
            'title' => $title,
        ];
    }

    private function looksLikeModuleReference(string $value): bool
    {
        return (bool) preg_match('/^(?=.*\d)[A-Z0-9]+(?:-[A-Z0-9]+)+$/i', $value);
    }
}
