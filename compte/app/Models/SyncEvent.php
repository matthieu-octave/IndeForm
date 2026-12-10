<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Événement du journal lu par les modules (GET /api/v1/events, spec § 5.4).
 * payload.modules : codes des modules concernés ; seul un module cité voit l'événement.
 */
class SyncEvent extends Model
{
    public const UPDATED_AT = null;

    /** Durée de conservation : un module qui n'a pas lu le journal depuis plus longtemps doit tout resynchroniser. */
    public const RETENTION_DAYS = 30;

    protected $table = 'events';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'created_at' => 'datetime'];
    }

    public static function emit(string $type, ?Workspace $workspace, ?string $subjectUuid, array $payload): self
    {
        return static::create([
            'uuid' => (string) Str::uuid(),
            'workspace_id' => $workspace?->id,
            'type' => $type,
            'subject_uuid' => $subjectUuid,
            'payload' => $payload,
            'created_at' => now(),
        ]);
    }

    /** Forme publique : jamais d'identifiant interne. */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'subject' => $this->subject_uuid,
            'payload' => collect($this->payload)->except('modules')->all(),
            'at' => $this->created_at?->toIso8601String(),
        ];
    }
}
