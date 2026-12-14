<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\ComparesCastableAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Heure au format « HH:MM », quel que soit le moteur : SQLite rend la valeur telle qu'enregistrée (« 09:00 »),
 * MySQL rend une colonne TIME avec les secondes (« 09:00:00 »). Sans ce cast, une simple relecture
 * passerait pour une modification (statut d'intervention remis à valider) et les formulaires
 * refuseraient la valeur affichée (règle date_format:H:i).
 */
class HourMinute implements CastsAttributes, ComparesCastableAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : substr((string) $value, 0, 5);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : substr((string) $value, 0, 5);
    }

    /** « 09:00 » saisi et « 09:00:00 » relu en base sont la même heure : pas de modification. */
    public function compare(Model $model, string $key, mixed $firstValue, mixed $secondValue): bool
    {
        return $this->get($model, $key, $firstValue, []) === $this->get($model, $key, $secondValue, []);
    }
}
