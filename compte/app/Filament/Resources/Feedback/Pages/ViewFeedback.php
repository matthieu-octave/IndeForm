<?php

namespace App\Filament\Resources\Feedback\Pages;

use App\Filament\Resources\Feedback\FeedbackResource;
use App\Models\Feedback;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewFeedback extends ViewRecord
{
    protected static string $resource = FeedbackResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        // Ouvrir le retour le marque comme lu (le statut, lui, ne change que sur décision de l'administrateur).
        if ($this->record->unread_by_admin) {
            $this->record->forceFill(['unread_by_admin' => false])->saveQuietly();
        }
    }

    public function getTitle(): string
    {
        return $this->record->subject;
    }

    protected function getHeaderActions(): array
    {
        return [
            FeedbackResource::answerAction(),
            Action::make('markUnread')->label('Marquer comme non lu')->icon(Heroicon::OutlinedEnvelope)->color('gray')
                ->visible(fn (Feedback $record) => ! $record->unread_by_admin)
                ->action(function (Feedback $record) {
                    $record->forceFill(['unread_by_admin' => true])->saveQuietly();
                    $this->redirect(FeedbackResource::getUrl('index'));
                }),
        ];
    }
}
