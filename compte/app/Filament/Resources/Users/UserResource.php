<?php

namespace App\Filament\Resources\Users;

use App\Actions\DeleteAccount;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Http\Controllers\InvitationController;
use App\Models\AuditLog;
use App\Models\Module;
use App\Models\User;
use App\Models\WorkspaceModule;
use App\Support\Tokens;
use App\Support\Usage;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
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

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $modelLabel = 'compte';

    protected static ?string $pluralModelLabel = 'comptes';

    protected static ?string $navigationLabel = 'Comptes';

    protected static ?int $navigationSort = 1;

    public const TYPES = ['beta' => 'Bêta', 'trial' => 'Essai', 'internal' => 'Interne', 'customer' => 'Client'];

    public static function form(Schema $schema): Schema
    {
        $creating = $schema->getOperation() === 'create';

        return $schema->components([
            Section::make('Identité')->columns(2)->schema([
                TextInput::make('name')->label('Nom')->required()->maxLength(255),
                TextInput::make('email')->label('Adresse e-mail')->email()->required()->maxLength(255)->unique(ignoreRecord: true),
                Select::make('account_type')->label('Type de compte')->options(self::TYPES)->default('beta')->required(),
                Toggle::make('is_admin')->label('Accès à la console d’administration')->hidden($creating)
                    ->disabled(fn (?User $record) => $record?->is(auth()->user())),
                Textarea::make('admin_note')->label('Note interne')->columnSpanFull()->rows(2),
            ]),
            Section::make('Modules et durée')->visible($creating)->columns(2)->schema([
                CheckboxList::make('modules')->label('Modules à activer')
                    ->options(fn () => Module::where('is_available', true)->orderBy('position')->pluck('name', 'code')->all())
                    ->default(['pilot'])
                    ->rule(fn ($get) => function (string $attribute, $value, $fail) use ($get) {
                        if (in_array('studio', (array) $value, true) && ! in_array('pilot', (array) $value, true) && $get('account_type') !== 'internal') {
                            $fail('Form’Studio ne peut être activé qu’avec Form’Pilot (sauf compte interne).');
                        }
                    }),
                DatePicker::make('ends_at')->label('Accès jusqu’au')->native(false)->displayFormat('d/m/Y')->helperText('Vide = sans limite (bêta).')->minDate(now()->addDay()),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $logins = Usage::loginsSince(30);

        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('currentWorkspace.entitlements'))
            ->columns([
                TextColumn::make('name')->label('Nom')->description(fn (User $r) => $r->email)->searchable(['name', 'email'])->sortable(),
                TextColumn::make('account_type')->label('Type')->badge()->formatStateUsing(fn ($state) => self::TYPES[$state] ?? $state),
                TextColumn::make('modules')->label('Modules')->badge()->state(fn (User $r) => $r->currentWorkspace?->entitlements
                    ->map(fn (WorkspaceModule $e) => $e->module_code.' · '.WorkspaceModule::STATUSES[$e->status])->all() ?? [])
                    ->color(fn (string $state) => str_contains($state, 'Actif') ? 'success' : (str_contains($state, 'Essai') ? 'warning' : 'gray')),
                TextColumn::make('state')->label('État')->badge()->state(fn (User $r) => match (true) {
                    $r->isSuspended() => 'Suspendu',
                    $r->isPendingInvitation() => 'Invitation envoyée',
                    ! $r->hasVerifiedEmail() => 'E-mail à confirmer',
                    default => 'Actif',
                })->color(fn (string $state) => match ($state) {
                    'Actif' => 'success', 'Suspendu' => 'danger', default => 'warning',
                }),
                TextColumn::make('last_login_at')->label('Dernière connexion')->since()->placeholder('jamais')->sortable(),
                TextColumn::make('logins_30')->label('Connexions 30 j')->state(fn (User $r) => $logins[$r->id] ?? 0)->alignEnd(),
                IconColumn::make('is_admin')->label('Admin')->boolean()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Créé le')->date('d/m/Y')->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('account_type')->label('Type')->options(self::TYPES),
                TernaryFilter::make('suspended_at')->label('Suspendu')->nullable(),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('resendInvitation')->label('Renvoyer l’invitation')->icon(Heroicon::OutlinedEnvelope)
                    ->visible(fn (User $r) => $r->isPendingInvitation())
                    ->requiresConfirmation()
                    ->action(function (User $r) {
                        InvitationController::send($r, auth()->user())
                            ? Notification::make()->title('Invitation renvoyée à '.$r->email)->success()->send()
                            : Notification::make()->title('L’invitation n’a pas pu être envoyée à '.$r->email)
                                ->body('Le serveur d’e-mail l’a refusée (adresse inconnue ou configuration des e-mails). Détail dans le journal.')->danger()->persistent()->send();
                    }),
                Action::make('suspend')->label('Suspendre')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                    ->visible(fn (User $r) => ! $r->isSuspended() && ! $r->is(auth()->user()))
                    ->requiresConfirmation()->modalDescription('La personne est déconnectée (des modules aussi, en 15 minutes au plus) et ne peut plus se connecter. Ses données sont conservées.')
                    ->action(function (User $r) {
                        $r->forceFill(['suspended_at' => now()])->save();
                        Tokens::revokeAll($r); // les modules le déconnectent à leur vérification suivante
                        AuditLog::record('user.suspended', auth()->user(), $r);
                    }),
                Action::make('reactivate')->label('Réactiver')->icon(Heroicon::OutlinedCheckCircle)->color('success')
                    ->visible(fn (User $r) => $r->isSuspended())
                    ->requiresConfirmation()
                    ->action(function (User $r) {
                        $r->forceFill(['suspended_at' => null])->save();
                        AuditLog::record('user.reactivated', auth()->user(), $r);
                    }),
                self::deleteAction(),
            ]);
    }

    /**
     * Suppression définitive (vue de la console) : confirmation en recopiant l'adresse.
     * Le travail est fait par App\Actions\DeleteAccount.
     */
    public static function deleteAction(): Action
    {
        return Action::make('deleteAccount')->label('Supprimer')->icon(Heroicon::OutlinedTrash)->color('danger')
            ->visible(fn (User $r) => DeleteAccount::refusal($r, auth()->user()) === null)
            ->modalHeading(fn (User $r) => 'Supprimer le compte de '.$r->name)
            ->modalDescription('La personne est déconnectée de partout (des modules aussi, en 15 minutes au plus) et ne pourra plus se connecter. '
                .'Ses accès aux modules sont résiliés et ses données Form’Pilot (clients, interventions) sont effacées dans l’heure, '
                .'sauf si elle a des factures émises. Ses retours bêta restent dans la console. L’adresse e-mail pourra être réinvitée.')
            ->modalIcon(Heroicon::OutlinedTrash)
            ->modalSubmitActionLabel('Supprimer définitivement')
            ->schema(fn (User $r) => [
                TextInput::make('confirmation')->label('Pour confirmer, recopiez l’adresse : '.$r->email)
                    ->required()->autocomplete(false)
                    ->rule(fn () => function (string $attribute, $value, $fail) use ($r) {
                        if (mb_strtolower(trim((string) $value)) !== mb_strtolower($r->email)) {
                            $fail('L’adresse ne correspond pas.');
                        }
                    }),
            ])
            ->action(function (User $r) {
                $email = $r->email;
                app(DeleteAccount::class)($r, auth()->user());
                Notification::make()->title('Compte '.$email.' supprimé')->success()->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
