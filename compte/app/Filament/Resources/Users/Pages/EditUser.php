<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Http\Controllers\InvitationController;
use App\Models\AuditLog;
use App\Support\Mailing;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [UserResource::deleteAction()->after(fn () => $this->redirect(UserResource::getUrl('index')))];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $before = $record->only(['email', 'is_admin', 'account_type']);
        $record->forceFill(collect($data)->only(['name', 'email', 'account_type', 'is_admin', 'admin_note'])->all());
        if ($record->isDirty('email')) {
            $record->email_verified_at = null;
        }
        $record->save();

        foreach ($before as $field => $value) {
            if ($record->{$field} !== $value) {
                AuditLog::record('admin.user.'.$field.'_changed', auth()->user(), $record);
            }
        }
        if ($record->wasChanged('email')) {
            // Invitation pas encore acceptée : nouveau lien de choix du mot de passe à la nouvelle adresse.
            $sent = $record->isPendingInvitation()
                ? InvitationController::send($record, auth()->user())
                : Mailing::attempt(fn () => $record->sendEmailVerificationNotification());
            if (! $sent) {
                Notification::make()->title('Adresse modifiée, mais l’e-mail n’a pas pu être envoyé à '.$record->email)->danger()->persistent()->send();
            }
        }

        return $record;
    }
}
