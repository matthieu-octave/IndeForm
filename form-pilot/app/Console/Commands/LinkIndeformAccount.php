<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Relie un compte Form'Pilot existant (et toutes ses données) à un compte du Compte Indé'Form,
 * avant de passer en connexion unique. Le rapprochement se fait par UUID, jamais par e-mail.
 */
class LinkIndeformAccount extends Command
{
    protected $signature = 'formpilot:relier-compte {email : adresse du compte Form’Pilot} {uuid : UUID du compte sur le Compte Indé’Form}';

    protected $description = 'Relie un compte Form’Pilot existant à son compte Indé’Form (connexion unique)';

    public function handle(): int
    {
        $uuid = Str::lower(trim($this->argument('uuid')));
        if (! Str::isUuid($uuid)) {
            $this->error('UUID invalide.');

            return self::FAILURE;
        }

        $user = User::firstWhere('email', Str::lower($this->argument('email')));
        if (! $user) {
            $this->error('Aucun compte Form’Pilot avec cette adresse.');

            return self::FAILURE;
        }

        $owner = User::where('uuid', $uuid)->where('id', '!=', $user->id)->first();
        if ($owner) {
            $this->error("Cet UUID est déjà relié au compte {$owner->email}.");

            return self::FAILURE;
        }
        if ($user->uuid && $user->uuid !== $uuid && ! $this->confirm("Ce compte est déjà relié à {$user->uuid}. Le relier à {$uuid} ?")) {
            return self::FAILURE;
        }

        $user->forceFill(['uuid' => $uuid])->save();
        $this->info("Compte {$user->email} relié au compte Indé’Form {$uuid}. Ses données seront retrouvées à la connexion unique.");

        return self::SUCCESS;
    }
}
