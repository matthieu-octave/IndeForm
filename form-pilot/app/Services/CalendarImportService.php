<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Intervention;
use Carbon\Carbon;
use Illuminate\Support\Str;
use InvalidArgumentException;

class CalendarImportService
{
    public function __construct(
        private readonly CalendarEventTitleParser $titleParser,
        private readonly WorkDuration $workDuration,
    ) {}

    /**
     * Importe un événement déjà normalisé par un connecteur calendrier.
     *
     * @param  array{external_id: string, title: string, starts_at: string, ends_at: string, location?: ?string, is_billable?: bool, all_day?: bool}  $event
     */
    public function import(string $source, array $event, int $userId): ?Intervention
    {
        if (! in_array($source, ['google_calendar', 'outlook_calendar'], true)) {
            throw new InvalidArgumentException('La source du calendrier est invalide.');
        }

        if (blank($event['external_id'] ?? null)) {
            return null;
        }

        $intervention = Intervention::forUser($userId)->with('invoiceLine')
            ->where('source', $source)->where('external_id', $event['external_id'])->first();

        if (! ($attributes = $this->planningAttributes($event, $userId, $intervention))) {
            return null;
        }

        if ($intervention?->invoiceLine) {
            return null;
        }

        if (! $intervention) {
            return Intervention::forUser($userId)->create([
                ...$attributes,
                'source' => $source,
                'external_id' => $event['external_id'],
                'is_billable' => $event['is_billable'] ?? true,
                'status' => 'pending_validation',
            ]);
        }

        $intervention->fill($attributes);

        // Seule la durée change (règle de pause revue, événement identique) : on corrige sans
        // renvoyer l'intervention en validation.
        if ($intervention->isDirty() && array_keys($intervention->getDirty()) !== ['duration_minutes']) {
            $intervention->status = 'pending_validation';
        }

        if ($intervention->isDirty()) {
            $intervention->save();
        }

        return $intervention;
    }

    /**
     * Champs de planning lus dans l'événement. Avec un titre court, le groupe, la référence
     * et l'intitulé absents de l'agenda gardent ce qui a été complété dans Form'Pilot.
     */
    public function planningAttributes(array $event, int $userId, ?Intervention $current = null): ?array
    {
        if (($event['all_day'] ?? false) || blank($event['title'] ?? null)) {
            return null;
        }

        foreach (['starts_at', 'ends_at'] as $key) {
            if (! is_string($event[$key] ?? null) || ! preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}/', $event[$key])) {
                return null;
            }
        }

        try {
            $zone = config('app.timezone');
            $startsAt = Carbon::parse($event['starts_at'], $zone)->setTimezone($zone)->startOfMinute();
            $endsAt = Carbon::parse($event['ends_at'], $zone)->setTimezone($zone)->startOfMinute();
        } catch (\Throwable) {
            return null;
        }

        if (! $startsAt->isSameDay($endsAt) || $endsAt->format('H:i') <= $startsAt->format('H:i')) {
            return null;
        }

        $parsedTitle = $this->titleParser->parse(
            $event['title'],
            Client::forUser($userId)->where('active', true)->orderBy('name')->get(),
        );

        if (! $parsedTitle) {
            return null;
        }

        $keep = $current && $current->client_id === $parsedTitle['client']->id;

        return [
            'client_id' => $parsedTitle['client']->id,
            'group_name' => $parsedTitle['group_name'] ?? ($keep ? $current->group_name : null),
            'module_reference' => $parsedTitle['module_reference'] ?? ($keep ? $current->module_reference : null),
            'title' => $parsedTitle['title'] === CalendarEventTitleParser::DEFAULT_TITLE && $keep && filled($current->title)
                ? $current->title : $parsedTitle['title'],
            'scheduled_on' => $startsAt->toDateString(),
            'starts_at' => $startsAt->format('H:i'),
            'ends_at' => $endsAt->format('H:i'),
            'duration_minutes' => $this->workDuration->minutes($userId, $startsAt->format('H:i'), $endsAt->format('H:i'), $parsedTitle['client']->id),
            'location' => filled($event['location'] ?? null) ? Str::substr($event['location'], 0, 255) : null,
        ];
    }
}
