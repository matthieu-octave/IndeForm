<?php

namespace App\Filament\Resources\Workspaces;

use App\Filament\Resources\Workspaces\Pages\EditWorkspace;
use App\Filament\Resources\Workspaces\Pages\ListWorkspaces;
use App\Filament\Resources\Workspaces\RelationManagers\EntitlementsRelationManager;
use App\Models\Workspace;
use App\Models\WorkspaceModule;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class WorkspaceResource extends Resource
{
    protected static ?string $model = Workspace::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice;

    protected static ?string $modelLabel = 'espace';

    protected static ?string $pluralModelLabel = 'espaces';

    protected static ?string $navigationLabel = 'Espaces et modules';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Nom de l’espace')->required()->maxLength(255),
            TextInput::make('legal_name')->label('Raison sociale')->maxLength(255),
            TextInput::make('siret')->label('SIRET')->regex('/^\d{3}\s?\d{3}\s?\d{3}\s?\d{5}$/'),
            Textarea::make('address')->label('Adresse')->rows(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['owner', 'entitlements']))
            ->columns([
                TextColumn::make('name')->label('Espace')->description(fn (Workspace $w) => $w->legal_name)->searchable(['name', 'legal_name'])->sortable(),
                TextColumn::make('owner.email')->label('Propriétaire')->searchable(),
                TextColumn::make('modules')->label('Modules')->badge()->state(fn (Workspace $w) => $w->entitlements
                    ->map(fn (WorkspaceModule $e) => $e->module_code.' · '.WorkspaceModule::STATUSES[$e->status]
                        .($e->ends_at ? ' → '.$e->ends_at->format('d/m/Y') : ''))->all())
                    ->color(fn (string $state) => str_contains($state, 'Actif') ? 'success' : (str_contains($state, 'Essai') || str_contains($state, 'Lecture') ? 'warning' : 'gray')),
                TextColumn::make('siret')->label('SIRET')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Créé le')->date('d/m/Y')->sortable(),
            ])
            ->recordActions([EditAction::make()->label('Gérer')]);
    }

    public static function getRelations(): array
    {
        return [EntitlementsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWorkspaces::route('/'),
            'edit' => EditWorkspace::route('/{record}/edit'),
        ];
    }
}
