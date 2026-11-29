<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;

class InvoiceLine extends Model
{
    use BelongsToUser;

    protected $fillable = [
        'user_id',
        'invoice_id',
        'intervention_id',
        'description',
        'service_date',
        'quantity_minutes',
        'unit_price_cents',
        'subtotal_cents',
        'planning_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'service_date' => 'date',
            'quantity_minutes' => 'integer',
            'unit_price_cents' => 'integer',
            'subtotal_cents' => 'integer',
            'planning_snapshot' => 'array',
        ];
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function intervention()
    {
        return $this->belongsTo(Intervention::class);
    }

    public static function planningFields(Intervention $intervention): array
    {
        return [
            'organisation' => $intervention->client->calendar_display_name,
            'group' => $intervention->group_name,
            'reference' => $intervention->module_reference,
            'title' => $intervention->title,
            'start' => substr($intervention->starts_at, 0, 5),
            'end' => substr($intervention->ends_at, 0, 5),
            'location' => $intervention->location,
        ];
    }
}
