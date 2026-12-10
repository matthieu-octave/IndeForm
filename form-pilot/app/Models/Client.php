<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;

class Client extends Model
{
    use BelongsToUser;

    protected $fillable = [
        'user_id',
        'name',
        'calendar_name',
        'module_reference_required',
        'contact_name',
        'billing_email',
        'billing_address',
        'hourly_rate_cents',
        'active',
        'lunch_break_start',
        'lunch_break_end',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'module_reference_required' => 'boolean',
            'hourly_rate_cents' => 'integer',
        ];
    }

    public function interventions()
    {
        return $this->hasMany(Intervention::class);
    }

    public function invoices()
    {
        return $this->hasMany(Invoice::class);
    }

    public function getHourlyRateEurosAttribute(): float
    {
        return $this->hourly_rate_cents / 100;
    }

    public function hasOwnLunchBreak(): bool
    {
        return filled($this->lunch_break_start) && filled($this->lunch_break_end);
    }

    public function getCalendarDisplayNameAttribute(): string
    {
        return $this->calendar_name ?: $this->name;
    }
}
