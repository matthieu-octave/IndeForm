<?php

namespace App\Services;

use App\Models\CalendarConflict;
use App\Models\CalendarConnection;
use App\Models\CalendarSyncRun;
use App\Models\Intervention;
use Closure;
use DomainException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class CalendarSyncService
{
    public const LOCK = 'formpilot:calendar-sync';

    public static function lockKey(int $userId): string
    {
        return self::LOCK.':'.$userId;
    }

    public function __construct(
        private readonly CalendarProviderApi $api,
        private readonly CalendarImportService $import,
    ) {}

    public function sync(CalendarConnection $connection, Carbon $from, Carbon $to, bool $publish = false, bool $automatic = false): array
    {
        return $this->track($connection, $from, $to, $publish, function (PendingRequest $client, array &$counts, array &$entries) use ($connection, $from, $to, $publish) {
            $tracked = $this->tracked($connection)->scheduledBetween($from, $to)->get()->keyBy('calendar_event_id');

            foreach ($this->api->events($connection, $client, $from, $to->copy()->addDay()) as $event) {
                if (blank($event['id'])) {
                    $counts['skipped']++;

                    continue;
                }

                $tracked->forget($event['id']);
                $outcome = $this->pull($connection, $event);
                $this->record($counts, $entries, $outcome, $event['title'] ?? null, $event['starts_at'] ?? null);
            }

            foreach ($tracked as $item) {
                $event = $this->api->event($connection, $client, $item->calendar_event_id);
                $outcome = $this->pull($connection, $event ?? $this->missing($item->calendar_event_id));
                $this->record($counts, $entries, $outcome, $item->calendar_label, $item->scheduled_on->toDateString(), $item->id);
            }

            if ($publish) {
                foreach ($this->publishable($connection)->scheduledBetween($from, $to)->orderBy('id')->get() as $item) {
                    try {
                        $this->publishItem($connection, $client, $item, $counts, $entries);
                    } catch (ConnectionException) {
                        // Une coupure réseau ne doit pas empêcher la publication des interventions suivantes.
                        $this->record($counts, $entries, 'errors', $item->calendar_label, $item->scheduled_on->toDateString(), $item->id);
                    }
                }
            }

            $connection->update(['last_synced_at' => now()]);
        }, $automatic);
    }

    /**
     * Publie une seule intervention (création, modification ou annulation), avec les mêmes contrôles
     * que la publication par période. Publier une intervention exclue la réintègre.
     */
    public function publishOne(CalendarConnection $connection, Intervention $intervention): array
    {
        $day = $intervention->scheduled_on->copy()->startOfDay();

        return $this->track($connection, $day, $day, true, function (PendingRequest $client, array &$counts, array &$entries) use ($connection, $intervention) {
            Intervention::forUser($connection->user_id)->whereKey($intervention->id)->where('source', 'manual')->update(['publish_excluded' => false]);
            $item = $this->publishable($connection)->whereKey($intervention->id)->first();

            if (! $item) {
                $counts['skipped']++;

                return;
            }

            $this->publishItem($connection, $client, $item, $counts, $entries);
        });
    }

    /**
     * Retire de l'agenda l'événement créé par Form'Pilot, sans annuler l'intervention : elle redevient
     * locale et la publication par période ne la renvoie plus. Un événement modifié dans l'agenda ouvre un conflit.
     */
    public function withdraw(CalendarConnection $connection, Intervention $intervention): array
    {
        $day = $intervention->scheduled_on->copy()->startOfDay();

        return $this->track($connection, $day, $day, true, function (PendingRequest $client, array &$counts, array &$entries) use ($connection, $intervention) {
            $item = Intervention::forUser($connection->user_id)->with('client')->whereKey($intervention->id)
                ->where('calendar_owned', true)->where('calendar_key', $connection->calendarKey())->whereNotNull('calendar_event_id')
                ->whereDoesntHave('invoiceLine')
                ->whereDoesntHave('calendarConflict', fn ($query) => $query->whereNull('resolved_at'))
                ->first();

            if (! $item) {
                $counts['skipped']++;

                return;
            }

            $label = $item->calendar_label;
            $date = $item->scheduled_on->toDateString();
            $remote = null;

            try {
                $remote = $this->api->event($connection, $client, $item->calendar_event_id);

                if ($remote && ! $remote['cancelled']) {
                    if ($remote['has_attendees'] || $remote['version'] !== $item->calendar_version) {
                        $outcome = $this->conflict($item, $remote, $remote['has_attendees'] ? 'attendees' : 'changed');
                        $this->record($counts, $entries, $outcome, $label, $date, $item->id);

                        return;
                    }

                    $this->api->delete($connection, $client, $remote);
                }

                $item->update([
                    'source' => 'manual', 'external_id' => null, 'calendar_key' => null, 'calendar_event_id' => null,
                    'calendar_version' => null, 'calendar_publish_id' => null, 'calendar_owned' => false,
                    'calendar_dirty_at' => null, 'publish_excluded' => true,
                ]);
                $this->record($counts, $entries, 'deleted', $label, $date, $item->id);
            } catch (RequestException $failure) {
                if ($remote && in_array($failure->response->status(), [404, 410, 412], true)) {
                    $latest = $this->api->event($connection, $client, $remote['id']) ?? $this->missing($remote['id']);
                    $outcome = $this->conflict($item, $latest, $latest['cancelled'] ? 'removed' : 'changed');
                    $this->record($counts, $entries, $outcome, $label, $date, $item->id);

                    return;
                }
                $this->record($counts, $entries, 'errors', $label, $date, $item->id, $failure->response->status());
            } catch (RuntimeException) {
                $this->record($counts, $entries, 'errors', $label, $date, $item->id);
            }
        });
    }

    private function track(CalendarConnection $connection, Carbon $from, Carbon $to, bool $publish, Closure $work, bool $automatic = false): array
    {
        return Cache::lock(self::lockKey($connection->user_id), 1800)->block(1, function () use ($connection, $from, $to, $publish, $work, $automatic) {
            $connection->refresh();
            if ($automatic && ! $connection->auto_import) {
                return [];
            }
            $run = CalendarSyncRun::forUser($connection->user_id)->create([
                'provider' => $connection->provider,
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'publishes' => $publish,
                'status' => 'running',
            ]);
            $counts = array_fill_keys(['pulled', 'updated', 'cancelled', 'unchanged', 'skipped', 'pushed', 'deleted', 'conflicts', 'errors'], 0);
            $entries = [];

            try {
                if (blank($connection->account_key)) {
                    throw new RuntimeException('Reconnectez le compte pour identifier l’agenda.');
                }

                $work($this->api->client($connection), $counts, $entries);
                $run->update(['status' => $counts['errors'] ? 'partial' : 'complete', 'summary' => $counts, 'entries' => $entries]);
            } catch (Throwable $failure) {
                $run->update(['status' => 'failed', 'entries' => $entries, 'summary' => [
                    ...$counts,
                    'http_status' => $failure instanceof RequestException ? $failure->response->status() : null,
                ]]);

                throw $failure;
            }

            return $counts;
        });
    }

    public function resolve(CalendarConflict $conflict, string $choice): void
    {
        Cache::lock(self::lockKey($conflict->intervention->user_id), 1800)->block(1, function () use ($conflict, $choice) {
            DB::transaction(function () use ($conflict, $choice) {
                $conflict->refresh();
                $item = $conflict->intervention;

                if ($conflict->resolved_at) {
                    throw new DomainException('Ce conflit ne peut plus être modifié.');
                }

                $event = $conflict->event;
                if ($choice === 'dismiss' && $item->invoiceLine()->exists()) {
                    $item->update(['calendar_version' => $event['version']]);
                    $conflict->update(['resolved_at' => now()]);

                    return;
                }

                if ($choice === 'dismiss' || $item->invoiceLine()->exists()) {
                    throw new DomainException('Ce conflit ne peut plus être modifié.');
                }

                if ($choice === 'calendar') {
                    $item->fill($this->calendarDecision($event, $item));
                    $item->calendar_dirty_at = null;
                } elseif ($item->calendar_owned && $event['cancelled'] && $item->status !== 'cancelled') {
                    // La prochaine publication crée un nouvel événement portant un autre identifiant.
                    $item->fill(['source' => 'manual', 'external_id' => null, 'calendar_event_id' => null,
                        'calendar_publish_id' => null, 'calendar_owned' => false, 'calendar_dirty_at' => now()]);
                } else {
                    $item->calendar_dirty_at = $item->calendar_owned && ! $event['has_attendees'] ? now() : null;
                }

                $item->calendar_version = $event['version'];
                if ($item->status === 'confirmed') {
                    $item->status = 'pending_validation';
                }
                $item->save();
                $conflict->update(['resolved_at' => now()]);
            });
        });
    }

    private function pull(CalendarConnection $connection, array $event): string
    {
        return DB::transaction(function () use ($connection, $event) {
            $key = $connection->calendarKey();
            $id = hash('sha256', $key.'|'.$event['id']);
            $item = $this->tracked($connection)->where('external_id', $id)->first();

            if (! $item && $event['publish_id']) {
                $publishId = $event['publish_id'];
                if ($connection->provider === 'google_calendar' && preg_match('/^([0-9a-f]{8})([0-9a-f]{4})([0-9a-f]{4})([0-9a-f]{4})([0-9a-f]{12})$/', $publishId, $parts)) {
                    $publishId = implode('-', array_slice($parts, 1));
                }
                $pending = Intervention::forUser($connection->user_id)->where('source', 'manual')->where('calendar_key', $key)->where('calendar_publish_id', $publishId)->first();

                if ($pending && ! $event['cancelled']) {
                    $pending->update($this->link($connection, $event) + ['calendar_owned' => true]);
                    $planning = $this->import->planningAttributes($event, $connection->user_id, $pending);
                    if ($event['has_attendees'] || ! $planning || (clone $pending)->fill($planning)->isDirty()) {
                        return $this->conflict($pending, $event, $event['has_attendees'] ? 'attendees' : ($planning ? 'changed' : 'invalid'));
                    }
                    // Une annulation faite avant ce rattachement reste à transmettre à l'agenda.
                    if ($pending->status !== 'cancelled') {
                        $pending->update(['calendar_dirty_at' => null]);
                    }

                    return 'unchanged';
                }
            }

            if ($item?->calendar_version === $event['version']) {
                return 'unchanged';
            }

            if ($item && $item->status === 'cancelled' && ! $item->calendar_dirty_at && $event['cancelled']) {
                $item->update(['calendar_version' => $event['version']]);

                return 'unchanged';
            }

            $attributes = $event['cancelled'] ? null : $this->import->planningAttributes($event, $connection->user_id, $item);

            if (! $item) {
                if (! $attributes) {
                    return 'skipped';
                }

                Intervention::forUser($connection->user_id)->firstOrCreate(['source' => $connection->provider, 'external_id' => $id], [
                    ...$attributes, ...$this->link($connection, $event), 'status' => 'pending_validation', 'is_billable' => true,
                ]);

                return 'pulled';
            }

            if ($item->invoiceLine()->exists()) {
                if ($event['cancelled'] || ! $attributes || (clone $item)->fill($attributes)->isDirty()) {
                    return $this->conflict($item, $event, 'invoiced');
                }
                $item->update(['calendar_version' => $event['version']]);

                return 'unchanged';
            }

            $changed = $attributes && (clone $item)->fill($attributes)->isDirty();
            if ($item->calendar_dirty_at || $item->calendar_owned || ! $attributes) {
                if ($event['cancelled'] && ! $item->calendar_dirty_at && ! $item->calendar_owned) {
                    $item->update(['status' => 'cancelled', 'calendar_version' => $event['version']]);

                    return 'cancelled';
                }
                if ($event['cancelled'] || ! $attributes || $changed) {
                    return $this->conflict($item, $event, $event['cancelled'] ? 'removed' : ($attributes ? 'changed' : 'invalid'));
                }
            }

            if ($changed) {
                $item->fill($attributes)->status = 'pending_validation';
            }
            $item->calendar_version = $event['version'];
            $item->save();

            return $changed ? 'updated' : 'unchanged';
        }, 3);
    }

    private function publishable(CalendarConnection $connection)
    {
        $key = $connection->calendarKey();

        return Intervention::forUser($connection->user_id)->with('client')
            ->whereDoesntHave('invoiceLine')
            ->whereDoesntHave('calendarConflict', fn ($query) => $query->whereNull('resolved_at'))
            ->where(function ($query) use ($key) {
                $query->where(fn ($local) => $local->where('source', 'manual')->whereIn('status', ['planned', 'confirmed'])
                    ->where('publish_excluded', false)
                    ->where(fn ($scope) => $scope->whereNull('calendar_key')->orWhere('calendar_key', $key)))
                    ->orWhere(fn ($owned) => $owned->where('calendar_owned', true)->where('calendar_key', $key)
                        ->whereNotNull('calendar_dirty_at')->whereNotIn('status', ['pending_validation']));
            });
    }

    private function publishItem(CalendarConnection $connection, PendingRequest $client, Intervention $item, array &$counts, array &$entries): void
    {
        $key = $connection->calendarKey();
        $remote = null;
        $label = $item->calendar_label;
        $date = $item->scheduled_on->toDateString();

        try {
            if ($item->calendar_event_id) {
                $remote = $this->api->event($connection, $client, $item->calendar_event_id);

                if (! $remote || $remote['cancelled'] || $remote['has_attendees'] || $remote['version'] !== $item->calendar_version) {
                    $remote ??= $this->missing($item->calendar_event_id);
                    $outcome = $this->conflict($item, $remote, $remote['has_attendees'] ? 'attendees' : ($remote['cancelled'] ? 'removed' : 'changed'));
                    $this->record($counts, $entries, $outcome, $label, $date, $item->id);

                    return;
                }
            }

            if ($item->status === 'cancelled' && $remote) {
                $this->api->delete($connection, $client, $remote);
                $this->acknowledge($item, ['calendar_version' => 'missing']);
                $this->record($counts, $entries, 'deleted', $label, $date, $item->id);

                return;
            }

            if (blank($item->group_name) || ($item->client->module_reference_required && blank($item->module_reference))) {
                $counts['skipped']++;

                return;
            }

            if (! $item->calendar_publish_id) {
                $item->update(['calendar_key' => $key, 'calendar_publish_id' => (string) Str::uuid()]);
            }

            $saved = $this->api->publish($connection, $client, $item, $remote);
            if (blank($saved['id']) || $saved['cancelled']) {
                throw new RuntimeException('Le fournisseur n’a pas confirmé la publication.');
            }
            $this->acknowledge($item, $this->link($connection, $saved) + ['calendar_owned' => true]);
            $this->record($counts, $entries, 'pushed', $label, $date, $item->id);
        } catch (RequestException $failure) {
            if ($remote && in_array($failure->response->status(), [404, 410, 412], true)) {
                $latest = $this->api->event($connection, $client, $remote['id']) ?? $this->missing($remote['id']);
                $outcome = $this->conflict($item, $latest, $latest['cancelled'] ? 'removed' : 'changed');
                $this->record($counts, $entries, $outcome, $label, $date, $item->id);

                return;
            }
            $this->record($counts, $entries, 'errors', $label, $date, $item->id, $failure->response->status());
        } catch (RuntimeException) {
            $this->record($counts, $entries, 'errors', $label, $date, $item->id);
        }
    }

    private function record(array &$counts, array &$entries, string $outcome, ?string $label, ?string $date, ?int $id = null, ?int $httpStatus = null): void
    {
        $counts[$outcome]++;

        if (in_array($outcome, ['unchanged', 'skipped'], true) || count($entries) >= 200) {
            return;
        }

        $entries[] = [
            'outcome' => $outcome, 'label' => Str::limit($label ?? '', 255),
            'date' => $date ? substr($date, 0, 10) : null, 'intervention' => $id, 'http_status' => $httpStatus,
        ];
    }

    private function acknowledge(Intervention $item, array $attributes): void
    {
        DB::transaction(function () use ($item, $attributes) {
            $current = Intervention::forUser($item->user_id)->findOrFail($item->id);
            $fields = ['client_id', 'group_name', 'module_reference', 'title', 'scheduled_on', 'starts_at', 'ends_at', 'location', 'status'];

            if ($current->only($fields) == $item->only($fields)) {
                $attributes['calendar_dirty_at'] = null;
            }

            $current->update($attributes);
        }, 3);
    }

    private function tracked(CalendarConnection $connection)
    {
        return Intervention::forUser($connection->user_id)->where('source', $connection->provider)->where('calendar_key', $connection->calendarKey());
    }

    private function link(CalendarConnection $connection, array $event): array
    {
        return [
            'source' => $connection->provider,
            'external_id' => hash('sha256', $connection->calendarKey().'|'.$event['id']),
            'calendar_key' => $connection->calendarKey(),
            'calendar_event_id' => $event['id'],
            'calendar_version' => $event['version'],
        ];
    }

    private function conflict(Intervention $item, array $event, string $reason): string
    {
        CalendarConflict::updateOrCreate(['intervention_id' => $item->id], [
            'provider' => $item->source, 'calendar_key' => $item->calendar_key,
            'reason' => $reason, 'event' => $event, 'resolved_at' => null,
        ]);

        return 'conflicts';
    }

    private function missing(string $id): array
    {
        return ['id' => $id, 'version' => 'missing', 'cancelled' => true, 'has_attendees' => false, 'publish_id' => null];
    }

    private function calendarDecision(array $event, Intervention $item): array
    {
        if ($event['cancelled']) {
            return ['status' => 'cancelled'];
        }

        $attributes = $this->import->planningAttributes($event, $item->user_id, $item);
        if (! $attributes) {
            throw new DomainException('Corrigez l’événement dans l’agenda ou gardez la version Form’Pilot.');
        }

        return $attributes + ['status' => 'pending_validation'];
    }
}
