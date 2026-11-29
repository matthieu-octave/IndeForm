<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CalendarConflict extends Model
{
    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->whereHas('intervention', fn (Builder $interventions) => $interventions->forUser($userId));
    }

    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        $userId = auth()->id();
        abort_if($userId === null, 404);

        return parent::resolveRouteBindingQuery($query->forUser($userId), $value, $field);
    }

    protected $fillable = ['intervention_id', 'provider', 'calendar_key', 'reason', 'event', 'resolved_at'];

    protected $casts = ['event' => 'array', 'resolved_at' => 'datetime'];

    public function intervention()
    {
        return $this->belongsTo(Intervention::class);
    }
}
