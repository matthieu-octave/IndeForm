<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;

class CalendarConnection extends Model
{
    use BelongsToUser;

    protected $fillable = [
        'user_id',
        'provider',
        'email',
        'account_key',
        'auto_import',
        'calendar_id',
        'access_token',
        'refresh_token',
        'token_expires_at',
        'last_synced_at',
    ];

    protected $hidden = ['access_token', 'refresh_token'];

    public function calendarKey(): string
    {
        return hash('sha256', json_encode([$this->provider, $this->account_key, $this->calendar_id], JSON_THROW_ON_ERROR));
    }

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'token_expires_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'auto_import' => 'boolean',
        ];
    }
}
