<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class SetOwnerPassword extends Command
{
    protected $signature = 'formpilot:compte {email} {--reset : Remplacer le mot de passe du compte existant}';

    protected $description = 'Crée le compte Form’Pilot ou réinitialise son mot de passe';

    public function handle(): int
    {
        $email = Str::lower($this->argument('email'));
        $owner = User::query()->first();

        if (($owner && (! $this->option('reset') || $owner->email !== $email)) || (! $owner && $this->option('reset'))) {
            $this->error('Utilisez l’adresse du compte existant avec --reset, ou créez le premier compte sans --reset.');

            return self::FAILURE;
        }

        $password = $this->secret('Mot de passe (au moins 12 caractères)');
        $validator = Validator::make([
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $this->secret('Confirmez le mot de passe'),
        ], ['email' => 'required|email|max:255', 'password' => 'required|string|min:12|max:72|confirmed']);

        if ($validator->fails() || strlen((string) $password) > 72) {
            $this->error('Vérifiez l’adresse et les deux saisies du mot de passe (72 octets maximum).');

            return self::FAILURE;
        }

        ($owner ?? new User)->fill(['name' => $owner?->name ?? 'Gestionnaire', 'email' => $email, 'password' => $password])->save();
        $this->info('Compte Form’Pilot prêt.');

        return self::SUCCESS;
    }
}
