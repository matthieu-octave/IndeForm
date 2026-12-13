<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\ComparesCastableAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Heure d'une colonne `time`, toujours au format « HH:MM ».
 *
 * SQLite rend la valeur telle qu'elle a été écrite (« 09:00 ») ; MySQL et PostgreSQL ajoutent
 * les secondes (« 09:00:00 »). Sans ce cast, une simple relecture faisait croire à une modification.
 */
class HeureMinute implements CastsAttributes, ComparesCastableAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return self::normaliser($value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return self::normaliser($value);
    }

    public function compare(Model $model, string $key, mixed $firstValue, mixed $secondValue): bool
    {
        return self::normaliser($firstValue) === self::normaliser($secondValue);
    }

    private static function normaliser(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : substr((string) $value, 0, 5);
    }
}
