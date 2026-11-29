<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

trait BelongsToUser
{
    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->withAttributes(['user_id' => $userId]);
    }

    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        $userId = auth()->id();
        abort_if($userId === null, 404);

        return parent::resolveRouteBindingQuery($query->forUser($userId), $value, $field);
    }
}
