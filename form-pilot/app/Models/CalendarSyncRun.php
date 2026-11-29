<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;

class CalendarSyncRun extends Model
{
    use BelongsToUser;

    protected $fillable = ['user_id', 'provider', 'from', 'to', 'publishes', 'status', 'summary', 'entries'];

    protected $casts = ['from' => 'date', 'to' => 'date', 'publishes' => 'boolean', 'summary' => 'array', 'entries' => 'array'];
}
