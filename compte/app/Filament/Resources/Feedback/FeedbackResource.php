<?php

namespace App\Filament\Resources\Feedback;

use App\Filament\Resources\Feedback\Pages\ListFeedback;
use App\Filament\Resources\Feedback\Pages\ViewFeedback;
use App\Models\Feedback;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Boîte de réception des retours de la bêta : lecture, réponse, statut (visible par l'utilisateur). */
class FeedbackResource extends Resource
{
    protected static ?string $model = Feedback::class;

    protected static ?string $slug = 'retours';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInbox;

    protected static ?string $modelLabel = 'retour';

    protected static ?string $pluralModelLabel = 'retours bêta';

    protected static ?string $navigationLabel = 'Retours bêta';

    protected static ?int $navigationSort = 0;

    public const STATUS_COLORS = ['new' => 'gray', 'acknowledged' => 'info', 'handled' => 'warning', 'resolved' => 'success'];

    public const SEVERITY_COLORS = ['blocking' => 'danger', 'major' => 'warning', 'minor' => 'gray'];

    public static function canCreate(): bool
    {
        return false;
    }

    /** Nombre de retours à lire (nouveaux ou avec un message de l'utilisateur). */
    public static function getNavigationBadge(): ?string
    {
        $count = Feedback::where('unread_by_admin', true)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return Feedback::where('unread_by_admin', true)->where('severity', 'blocking')->exists() ? 'danger' : 'warning';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('last_activity_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user'))
            ->recordClasses(fn (Feedback $r) => $r->unread_by_admin ? 'font-semibold' : null)
            ->columns([
                IconColumn::make('unread_by_admin')->label('')->boolean()->trueIcon(Heroicon::OutlinedEnvelope)->falseIcon(Heroicon::OutlinedEnvelopeOpen)
                    ->trueColor('warning')->falseColor('gray')->tooltip(fn (Feedback $r) => $r->unread_by_admin ? 'À lire' : 'Lu'),
                TextColumn::make('subject')->label('Sujet')->limit(60)->searchable(['subject', 'description'])
                    ->description(fn (Feedback $r) => Feedback::KINDS[$r->kind].' · '.Feedback::MODULES[$r->module]),
                TextColumn::make('user.name')->label('De')->description(fn (Feedback $r) => $r->user?->email)->searchable(),
                TextColumn::make('severity')->label('Criticité')->badge()
                    ->formatStateUsing(fn ($state) => Feedback::SEVERITIES[$state] ?? $state)
                    ->color(fn ($state) => self::SEVERITY_COLORS[$state] ?? 'gray')->sortable(),
                TextColumn::make('status')->label('Statut')->badge()
                    ->formatStateUsing(fn ($state) => Feedback::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => self::STATUS_COLORS[$state] ?? 'gray'),
                TextColumn::make('last_activity_at')->label('Activité')->since()->sortable(),
                TextColumn::make('created_at')->label('Reçu le')->dateTime('d/m/Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('Statut')->options(Feedback::STATUSES)->multiple()
                    ->default(['new', 'acknowledged', 'handled']),
                SelectFilter::make('severity')->label('Criticité')->options(Feedback::SEVERITIES),
                SelectFilter::make('kind')->label('Type')->options(Feedback::KINDS),
                SelectFilter::make('module')->label('Module')->options(Feedback::MODULES),
                TernaryFilter::make('unread_by_admin')->label('À lire'),
            ])
            ->recordActions([
                ViewAction::make()->label('Ouvrir'),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Retour')->columns(3)->columnSpanFull()->schema([
                TextEntry::make('user.name')->label('De')->state(fn (Feedback $r) => $r->user ? $r->user->name.' ('.$r->user->email.')' : '—'),
                TextEntry::make('kind')->label('Type')->formatStateUsing(fn ($state, Feedback $r) => Feedback::KINDS[$state].' · '.Feedback::MODULES[$r->module]),
                TextEntry::make('created_at')->label('Reçu le')->dateTime('d/m/Y H:i'),
                TextEntry::make('severity')->label('Criticité')->badge()
                    ->formatStateUsing(fn ($state) => Feedback::SEVERITIES[$state] ?? $state)->color(fn ($state) => self::SEVERITY_COLORS[$state] ?? 'gray'),
                TextEntry::make('status')->label('Statut (visible par l’utilisateur)')->badge()
                    ->formatStateUsing(fn ($state) => Feedback::STATUSES[$state] ?? $state)->color(fn ($state) => self::STATUS_COLORS[$state] ?? 'gray'),
                TextEntry::make('frequency')->label('Se reproduit')->formatStateUsing(fn ($state) => Feedback::FREQUENCIES[$state] ?? $state)->placeholder('—'),
                TextEntry::make('context')->label('Ce qu’il ou elle faisait')->columnSpanFull()->placeholder('—'),
                TextEntry::make('description')->label('Ce qui s’est passé / message')->columnSpanFull(),
                TextEntry::make('expected')->label('Ce qui était attendu')->columnSpanFull()->placeholder('—'),
                TextEntry::make('page_url')->label('Page')->columnSpanFull()->placeholder('—')
                    ->url(fn ($state) => $state, shouldOpenInNewTab: true),
                TextEntry::make('user_agent')->label('Navigateur')->columnSpanFull()->placeholder('—')->size('sm')->color('gray'),
            ]),
            Section::make('Échanges')->columnSpanFull()->schema([
                ViewEntry::make('messages')->hiddenLabel()->view('filament.feedback-thread'),
            ]),
        ]);
    }

    /** Réponse et/ou changement de statut ; la réponse écrite part aussi par e-mail. */
    public static function answerAction(): Action
    {
        return Action::make('answer')->label('Répondre / changer le statut')->icon(Heroicon::OutlinedChatBubbleLeftRight)->color('primary')
            ->modalSubmitActionLabel('Envoyer')
            ->fillForm(fn (Feedback $record) => ['status' => $record->status === 'new' ? 'acknowledged' : $record->status])
            ->schema([
                Textarea::make('body')->label('Réponse')->rows(6)->maxLength(10000)
                    ->helperText('Visible par l’utilisateur dans le Compte et envoyée par e-mail. Laisser vide pour changer seulement le statut.'),
                Select::make('status')->label('Statut')->options(Feedback::STATUSES)->required()->selectablePlaceholder(false),
            ])
            ->action(function (array $data, Feedback $record) {
                if (trim((string) ($data['body'] ?? '')) === '' && $data['status'] === $record->status) {
                    Notification::make()->title('Rien à envoyer : écrivez une réponse ou changez le statut.')->warning()->send();

                    return;
                }

                $mailed = $record->answer(auth()->user(), $data['body'] ?? null, $data['status']);

                match ($mailed) {
                    true => Notification::make()->title('Réponse envoyée à '.$record->user->email)->success()->send(),
                    false => Notification::make()->title('Réponse enregistrée, mais l’e-mail n’a pas pu partir')
                        ->body('L’utilisateur la verra dans le Compte. Détail dans le journal.')->warning()->persistent()->send(),
                    null => Notification::make()->title('Statut mis à jour : '.$record->statusLabel())->success()->send(),
                };
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFeedback::route('/'),
            'view' => ViewFeedback::route('/{record}'),
        ];
    }
}
