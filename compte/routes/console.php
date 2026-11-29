<?php

use App\Actions\CreateAccount;
use App\Models\AuditLog;
use App\Models\Module;
use App\Models\OAuthClient;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceModule;
use App\Support\Entitlements;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Laravel\Passport\ClientRepository;

Artisan::command('compte:create-user {email} {--name=} {--type=internal : customer, beta, trial ou internal} {--admin : accès à la console d’administration}', function (CreateAccount $createAccount) {
    $name = $this->option('name') ?: $this->ask('Nom');
    $password = $this->secret('Mot de passe (10 caractères minimum)');

    $validator = Validator::make(
        ['name' => $name, 'email' => $this->argument('email'), 'password' => $password, 'type' => $this->option('type')],
        [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', Password::defaults()],
            'type' => ['required', Rule::in(User::ACCOUNT_TYPES)],
        ],
    );
    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $error) {
            $this->error($error);
        }

        return 1;
    }

    // Compte créé par l'administrateur : l'adresse est considérée comme vérifiée.
    $user = $createAccount($name, $this->argument('email'), $password, $this->option('type'), verified: true);
    if ($this->option('admin')) {
        $user->forceFill(['is_admin' => true])->save();
        AuditLog::record('admin.granted', $user, $user);
    }
    $this->info("Compte créé pour {$user->email} (type {$user->account_type}".($user->is_admin ? ', administrateur' : '').'), avec son propre espace de travail.');

    return 0;
})->purpose('Créer un compte Indé’Form (inscription publique fermée)');

// Journal d'audit conservé 1 an.
Schedule::call(fn () => AuditLog::where('created_at', '<', now()->subYear())->delete())->daily()->name('purge-audit-logs');

// Fin des essais et abonnements : lecture seule pendant 30 jours, puis suspension.
Schedule::call(fn () => Entitlements::expire())->dailyAt('02:30')->name('expire-entitlements');

/*
 * Reprise des comptes de Form'Studio (spec § 7). Le fichier vient de « php artisan studio:export-accounts ».
 * Comptes et espaces sont créés avec les mêmes UUID et le même hash de mot de passe (bcrypt des deux côtés) :
 * le mot de passe actuel continue de marcher. Un compte dont l'adresse existe déjà ici est relié au compte
 * existant ; la correspondance des UUID est alors écrite dans --correspondances, à passer à
 * « php artisan studio:link-accounts » sur Studio.
 */
Artisan::command('compte:import-studio {file} {--correspondances=correspondances.json}', function () {
    $data = json_decode((string) @file_get_contents($this->argument('file')), true);
    if (($data['format'] ?? null) !== 'formstudio-accounts' || ! is_array($data['accounts'] ?? null)) {
        $this->error('Fichier illisible : attendu la sortie de « php artisan studio:export-accounts ».');

        return 1;
    }

    $map = ['users' => [], 'workspaces' => []];
    $created = $linked = 0;

    DB::transaction(function () use ($data, &$map, &$created, &$linked) {
        foreach ($data['accounts'] as $account) {
            $user = User::withTrashed()->where('uuid', $account['uuid'])->first()
                ?? User::withTrashed()->where('email', $account['email'])->first();

            if ($user) {
                $linked++;
                $this->warn("{$account['email']} : compte déjà présent, relié au compte existant.");
            } else {
                $user = new User(['name' => $account['name'], 'email' => $account['email']]);
                $user->uuid = $account['uuid'];
                $user->account_type = 'beta';
                $user->email_verified_at = $account['email_verified_at'] ? Carbon::parse($account['email_verified_at']) : now();
                $user->created_at = $account['created_at'] ? Carbon::parse($account['created_at']) : now();
                $user->setRawAttributes(['password' => $account['password_hash']] + $user->getAttributes());
                $user->save();

                $workspace = new Workspace(['name' => $account['workspace']['name'] ?? $account['name']]);
                if (! empty($account['workspace']['uuid']) && ! Workspace::withTrashed()->where('uuid', $account['workspace']['uuid'])->exists()) {
                    $workspace->uuid = $account['workspace']['uuid'];
                }
                $workspace->owner_user_id = $user->id;
                $workspace->save();
                $workspace->users()->attach($user->id, ['role' => 'owner']);
                $user->forceFill(['current_workspace_id' => $workspace->id])->save();
                AuditLog::record('account.imported', null, $user);
                $created++;
            }

            $workspace = $user->currentWorkspace;
            $map['users'][$account['uuid']] = $user->uuid;
            if (! empty($account['workspace']['uuid']) && $workspace) {
                $map['workspaces'][$account['workspace']['uuid']] = $workspace->uuid;
            }

            // Les comptes existants de Studio gardent leur accès : on n'applique pas ici la règle « Studio exige Pilot ».
            if ($workspace && ! $workspace->entitlements()->where('module_code', 'studio')->exists()) {
                WorkspaceModule::create(['workspace_id' => $workspace->id, 'module_code' => 'studio', 'status' => 'active', 'source' => 'manual', 'starts_at' => now()]);
                AuditLog::record('modules.changed', null, $workspace);
            }
        }
    });

    $differences = [
        'users' => array_filter($map['users'], fn ($new, $old) => $new !== $old, ARRAY_FILTER_USE_BOTH),
        'workspaces' => array_filter($map['workspaces'], fn ($new, $old) => $new !== $old, ARRAY_FILTER_USE_BOTH),
    ];
    $this->info("{$created} compte(s) créé(s), {$linked} relié(s) à un compte existant. Form’Studio activé pour chacun.");
    if ($differences['users'] || $differences['workspaces']) {
        file_put_contents($this->option('correspondances'), json_encode($differences, JSON_PRETTY_PRINT));
        $this->warn('Des identifiants diffèrent : copiez '.$this->option('correspondances').' sur Studio et lancez « php artisan studio:link-accounts '.$this->option('correspondances').' ».');
    }

    return 0;
})->purpose('Importer les comptes exportés de Form’Studio (mêmes UUID, mêmes mots de passe)');

/*
 * Client OAuth d'un module (connexion unique, spec § 4.1) : confidentiel, PKCE, sans écran de consentement,
 * avec le droit « client credentials » pour la synchronisation en tâche de fond.
 * Le secret n'est affiché qu'une fois (Passport ne garde que son empreinte).
 */
Artisan::command('compte:client-oauth {module : pilot, studio, stats, quali ou connect} {--redirect= : adresse de retour (par défaut <url du module>/auth/indeform/callback)} {--remplacer : révoquer le client actuel et en créer un nouveau}', function (ClientRepository $clients) {
    $module = Module::find($this->argument('module'));
    if (! $module) {
        $this->error('Module inconnu. Modules : '.Module::orderBy('position')->pluck('code')->join(', '));

        return 1;
    }

    $current = $module->oauth_client_id ? OAuthClient::find($module->oauth_client_id) : null;
    if ($current && ! $current->revoked && ! $this->option('remplacer')) {
        $this->warn("{$module->name} a déjà un client OAuth ({$current->getKey()}). Ajoutez --remplacer pour en créer un nouveau (l’ancien secret cessera de marcher).");

        return 1;
    }

    $redirect = $this->option('redirect') ?: ($module->base_url ? rtrim($module->base_url, '/').'/auth/indeform/callback' : null);
    if (! $redirect || ! filter_var($redirect, FILTER_VALIDATE_URL)) {
        $this->error('Adresse de retour manquante ou invalide : précisez --redirect=https://…');

        return 1;
    }

    $client = DB::transaction(function () use ($clients, $module, $redirect, $current) {
        $current?->forceFill(['revoked' => true])->save();
        $client = $clients->createAuthorizationCodeGrantClient($module->name, [$redirect], confidential: true);
        $client->forceFill(['grant_types' => ['authorization_code', 'refresh_token', 'client_credentials']])->save();
        $module->forceFill(['oauth_client_id' => $client->getKey()])->save();
        AuditLog::record('oauth.client_created', null, null);

        return $client;
    });

    $this->info("Client OAuth créé pour {$module->name}. À copier dans le .env du module (le secret ne sera plus affiché) :");
    $this->line('INDEFORM_CLIENT_ID='.$client->getKey());
    $this->line('INDEFORM_CLIENT_SECRET='.$client->plainSecret);
    $this->line('INDEFORM_REDIRECT_URI='.$redirect);

    return 0;
})->purpose('Créer le client OAuth d’un module pour la connexion unique');
