<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Droit d'un espace sur un module : la seule source de vérité des accès. */
class WorkspaceModule extends Model
{
    public const STATUSES = [
        'trial' => 'Essai',
        'active' => 'Actif',
        'grace' => 'Lecture seule',
        'suspended' => 'Suspendu',
        'cancelled' => 'Résilié',
    ];

    public const SOURCES = [
        'manual' => 'Manuel',
        'beta' => 'Bêta',
        'trial' => 'Essai',
        'subscription' => 'Abonnement',
    ];

    /** Statuts qui donnent accès au module (grace = lecture seule et export). */
    public const ACCESS_STATUSES = ['trial', 'active', 'grace'];

    protected $fillable = ['workspace_id', 'module_code', 'status', 'source', 'starts_at', 'ends_at'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class, 'module_code', 'code');
    }

    public function grantsAccess(): bool
    {
        return in_array($this->status, self::ACCESS_STATUSES, true);
    }
}
