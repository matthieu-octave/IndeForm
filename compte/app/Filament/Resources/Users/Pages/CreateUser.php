<?php

namespace App\Filament\Resources\Users\Pages;

use App\Actions\CreateAccount;
use App\Filament\Resources\Users\UserResource;
use App\Http\Controllers\InvitationController;
use App\Models\Module;
use App\Support\Entitlements;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Création d'un compte de bêta ou d'essai : utilisateur + espace + modules, puis e-mail d'invitation
 * (la personne choisit elle-même son mot de passe).
 */
class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected static bool $canCreateAnother = false;

    public bool $invitationFailed = false;

    protected static ?string $title = 'Nouveau compte de bêta ou d’essai';

    protected function handleRecordCreation(array $data): Model
    {
        $user = DB::transaction(function () use ($data) {
            $user = app(CreateAccount::class)($data['name'], $data['email'], null, $data['account_type']);
            $user->forceFill(['invited_by' => auth()->id(), 'admin_note' => $data['admin_note'] ?? null])->save();

            $endsAt = filled($data['ends_at'] ?? null) ? Carbon::parse($data['ends_at'])->endOfDay() : null;
            $status = $data['account_type'] === 'trial' ? 'trial' : 'active';
            $source = in_array($data['account_type'], ['beta', 'trial'], true) ? $data['account_type'] : 'manual';
            $codes = Module::whereIn('code', $data['modules'] ?? [])->orderBy('position')->pluck('code');
            foreach ($codes as $code) {
                Entitlements::grant($user->currentWorkspace, $code, $status, $source, $endsAt, auth()->user());
            }

            return $user;
        });

        // Le compte existe déjà : un échec d'envoi (SMTP) ne doit pas faire échouer le formulaire.
        try {
            $this->invitationFailed = ! InvitationController::send($user, auth()->user());
        } catch (\Throwable $e) {
            report($e);
            $this->invitationFailed = true;
        }

        return $user;
    }

    protected function getCreatedNotification(): ?Notification
    {
        return $this->invitationFailed
            ? Notification::make()->warning()->persistent()->title('Compte créé, mais l’invitation n’a pas pu être envoyée')
                ->body('Vérifiez la configuration des e-mails, puis utilisez « Renvoyer l’invitation » dans la liste des comptes.')
            : Notification::make()->success()->title('Compte créé, invitation envoyée');
    }
}
