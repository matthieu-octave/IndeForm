<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Http\Controllers\InvitationController;
use App\Models\AuditLog;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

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
            $record->isPendingInvitation()
                ? InvitationController::send($record, auth()->user())
                : $record->sendEmailVerificationNotification();
        }

        return $record;
    }
}
