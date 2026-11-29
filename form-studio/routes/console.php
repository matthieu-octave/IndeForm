<?php

use App\Actions\CreateAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Indeform;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

Artisan::command('studio:create-user {email} {--name=}', function (CreateAccount $createAccount) {
    if (Indeform::enabled()) {
        $this->error('Connexion unique active : créez le compte sur le Compte Indé’Form (php artisan compte:create-user).');

        return 1;
    }
    $name = $this->option('name') ?: $this->ask('Nom');
    $password = $this->secret('Mot de passe (10 caractères minimum)');

    $validator = Validator::make(
        ['name' => $name, 'email' => $this->argument('email'), 'password' => $password],
        [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', Password::min(10)],
        ],
    );
    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $error) {
            $this->error($error);
        }

        return 1;
    }

    $user = $createAccount($name, $this->argument('email'), $password);
    $this->info("Compte créé pour {$user->email}, avec son propre espace de travail.");

    return 0;
})->purpose('Créer un compte Form’Studio (inscription publique fermée)');

/*
 * Connexion unique Indé'Form, reprise des comptes (spec § 7).
 * 1. php artisan studio:export-accounts > comptes.json   (ici)
 * 2. php artisan compte:import-studio comptes.json --correspondances=correspondances.json   (sur le Compte)
 * 3. php artisan studio:link-accounts correspondances.json   (ici, seulement si le Compte a signalé des comptes déjà existants)
 */
Artisan::command('studio:export-accounts', function () {
    $accounts = User::with('workspace')->orderBy('id')->get()->map(fn (User $user) => [
        'uuid' => $user->uuid,
        'name' => $user->name,
        'email' => $user->email,
        'password_hash' => $user->getAuthPassword(),
        'email_verified_at' => $user->email_verified_at?->toIso8601String(),
        'created_at' => $user->created_at?->toIso8601String(),
        'workspace' => $user->workspace ? ['uuid' => $user->workspace->uuid, 'name' => $user->workspace->name] : null,
    ]);

    $this->line(json_encode(['format' => 'formstudio-accounts', 'version' => 1, 'accounts' => $accounts], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

    return 0;
})->purpose('Exporter les comptes Studio (avec le hash des mots de passe) pour le Compte Indé’Form');

Artisan::command('studio:link-accounts {file : fichier correspondances.json produit par compte:import-studio}', function () {
    $data = json_decode((string) @file_get_contents($this->argument('file')), true);
    if (! is_array($data['users'] ?? null)) {
        $this->error('Fichier de correspondances illisible.');

        return 1;
    }

    DB::transaction(function () use ($data) {
        foreach (['users' => User::class, 'workspaces' => Workspace::class] as $key => $model) {
            foreach ($data[$key] ?? [] as $old => $new) {
                if ($old === $new) {
                    continue;
                }
                if ($model::where('uuid', $new)->exists()) {
                    $this->warn("{$key} : {$new} existe déjà dans Studio, {$old} n’a pas été relié.");

                    continue;
                }
                $updated = $model::where('uuid', $old)->update(['uuid' => $new]);
                $this->info("{$key} : {$old} → {$new}".($updated ? '' : ' (introuvable)'));
            }
        }
    });

    return 0;
})->purpose('Relier les comptes Studio aux comptes Indé’Form qui existaient déjà (même adresse e-mail)');
