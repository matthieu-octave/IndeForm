<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    use BelongsToUser;

    protected $fillable = [
        'user_id',
        'client_id',
        'period',
        'status',
        'number',
        'subtotal_cents',
        'total_cents',
        'issued_on',
        'paid_on',
        'billing_snapshot',
        'draft_slot',
    ];

    protected function casts(): array
    {
        return [
            'period' => 'date',
            'subtotal_cents' => 'integer',
            'total_cents' => 'integer',
            'issued_on' => 'date',
            'paid_on' => 'date',
            'billing_snapshot' => 'array',
        ];
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function lines()
    {
        return $this->hasMany(InvoiceLine::class);
    }

    public function getTotalEurosAttribute(): float
    {
        return $this->total_cents / 100;
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'draft' => 'À finaliser',
            'issued' => 'Émise',
            'paid' => 'Payée',
            default => $this->status,
        };
    }
}
