<?php

namespace App\Models;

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
    ];

    protected function casts(): array
    {
        return [
            'scheduled_on' => 'date',
            'duration_minutes' => 'integer',
            'is_billable' => 'boolean',
            'calendar_dirty_at' => 'datetime',
            'calendar_owned' => 'boolean',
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

    public function getBillingDesignationAttribute(): string
    {
        return sprintf('%s - %s', $this->scheduled_on->format('d/m/Y'), $this->calendar_label);
    }
}
