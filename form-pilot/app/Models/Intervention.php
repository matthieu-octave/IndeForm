<?php

namespace App\Models;

use App\Casts\HeureMinute;
use App\Models\Concerns\BelongsToUser;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

class Intervention extends Model
{
    use BelongsToUser;

    public const STATUS_LABELS = [
        'pending_validation' => 'À valider',
        'planned' => 'Prévue',
        'confirmed' => 'Confirmée',
        'cancelled' => 'Annulée',
    ];

    protected $fillable = [
        'user_id',
        'client_id',
        'group_name',
        'module_reference',
        'title',
        'scheduled_on',
        'starts_at',
        'ends_at',
        'duration_minutes',
        'location',
        'status',
        'is_billable',
        'source',
        'external_id',
        'calendar_dirty_at',
        'calendar_key',
        'calendar_event_id',
        'calendar_version',
        'calendar_owned',
        'calendar_publish_id',
        'publish_excluded',
    ];

    public const PUBLICATION_LABELS = [
        'to_publish' => 'À publier',
        'unpublishable' => 'À compléter',
        'published' => 'Publiée',
        'to_update' => 'Modification à publier',
        'to_withdraw' => 'Annulation à publier',
        'conflict' => 'Conflit agenda',
        'excluded' => 'Non publiée',
        'imported' => 'Importée de l’agenda',
        'local' => 'Locale',
    ];

    public const PUBLICATION_HELP = [
        'to_publish' => 'Elle n’est pas encore dans votre agenda.',
        'unpublishable' => 'Ajoutez le groupe, et la référence module si l’organisme l’exige, pour pouvoir la publier.',
        'published' => 'L’événement de l’agenda est à jour.',
        'to_update' => 'Vos dernières modifications ne sont pas encore dans l’agenda.',
        'to_withdraw' => 'L’annulation n’est pas encore transmise : l’événement est toujours dans l’agenda.',
        'conflict' => 'L’événement a changé des deux côtés. Résolvez le conflit dans Connexions.',
        'excluded' => 'Elle reste prévue dans Form’Pilot, mais la publication par période l’ignore.',
        'imported' => 'L’événement a été créé dans l’agenda : Form’Pilot ne le modifie jamais.',
        'local' => 'Seules les interventions prévues ou confirmées, non facturées, sont publiées.',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_on' => 'date',
            'starts_at' => HeureMinute::class,
            'ends_at' => HeureMinute::class,
            'duration_minutes' => 'integer',
            'is_billable' => 'boolean',
            'calendar_dirty_at' => 'datetime',
            'calendar_owned' => 'boolean',
            'publish_excluded' => 'boolean',
        ];
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function invoiceLine()
    {
        return $this->hasOne(InvoiceLine::class);
    }

    public function calendarConflict()
    {
        return $this->hasOne(CalendarConflict::class);
    }

    public function scopeBillable($query)
    {
        return $query->where('is_billable', true)->where('status', 'confirmed')
            ->whereDoesntHave('calendarConflict', fn ($conflict) => $conflict->whereNull('resolved_at'));
    }

    public function scopeScheduledBetween($query, CarbonInterface $first, CarbonInterface $last)
    {
        return $query->where('scheduled_on', '>=', $first->toDateString())
            ->where('scheduled_on', '<', $last->copy()->addDay()->toDateString());
    }

    public function getHoursAttribute(): float
    {
        return round($this->duration_minutes / 60, 2);
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function getCalendarLabelAttribute(): string
    {
        return collect([
            $this->client?->calendar_display_name,
            $this->group_name,
            $this->module_reference,
            $this->title,
        ])->filter(fn (?string $part) => filled($part))->implode(' - ');
    }

    /**
     * État vis-à-vis de l'agenda, déduit des champs de suivi.
     * Charger client, invoiceLine et calendarConflict pour éviter les requêtes en boucle.
     */
    public function getPublicationStateAttribute(): string
    {
        if ($this->calendarConflict && ! $this->calendarConflict->resolved_at) {
            return 'conflict';
        }

        if ($this->calendar_owned) {
            if (! $this->calendar_dirty_at) {
                return 'published';
            }

            return $this->status === 'cancelled' ? 'to_withdraw' : 'to_update';
        }

        if ($this->source !== 'manual') {
            return 'imported';
        }

        if ($this->publish_excluded) {
            return 'excluded';
        }

        if (! in_array($this->status, ['planned', 'confirmed'], true) || $this->invoiceLine) {
            return 'local';
        }

        return $this->isPublishable() ? 'to_publish' : 'unpublishable';
    }

    public function getPublicationLabelAttribute(): string
    {
        return self::PUBLICATION_LABELS[$this->publication_state];
    }

    /** Groupe renseigné, et référence module si l'organisme l'exige : requis pour confirmer, facturer et publier. */
    public function isComplete(): bool
    {
        return filled($this->group_name) && ! ($this->client?->module_reference_required && blank($this->module_reference));
    }

    public function isPublishable(): bool
    {
        return $this->isComplete();
    }

    public function getBillingDesignationAttribute(): string
    {
        return sprintf('%s - %s', $this->scheduled_on->format('d/m/Y'), $this->calendar_label);
    }
}
