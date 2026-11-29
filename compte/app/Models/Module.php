<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module de la suite Indé'Form (catalogue). */
class Module extends Model
{
    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['code', 'name', 'tagline', 'base_url', 'is_available', 'is_public', 'position'];

    protected function casts(): array
    {
        return ['is_available' => 'boolean', 'is_public' => 'boolean'];
    }

    public static function catalogue()
    {
        return static::where('is_public', true)->orderBy('position')->get();
    }
}
