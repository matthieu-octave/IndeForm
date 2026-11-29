<?php

namespace App\Filament\Resources\Workspaces\RelationManagers;

use App\Models\AuditLog;
use App\Models\Module;
use App\Models\WorkspaceModule;
use App\Support\Entitlements;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Modules activés pour un espace : activer, prolonger, passer en lecture seule, suspendre. */
class EntitlementsRelationManager extends RelationManager
{
    protected static string $relationship = 'entitlements';

    protected static ?string $title = 'Modules';

    protected static ?string $modelLabel = 'module';

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('module_code')->label('Module')->required()
                ->options(fn () => Module::orderBy('position')->pluck('name', 'code')->all())
                ->disabledOn('edit')
                ->unique(table: 'workspace_modules', column: 'module_code', ignoreRecord: true,
                    modifyRuleUsing: fn ($rule) => $rule->where('workspace_id', $this->getOwnerRecord()->id)),
            Select::make('status')->label('Statut')->options(WorkspaceModule::STATUSES)->default('active')->required(),
            Select::make('source')->label('Origine')->options(WorkspaceModule::SOURCES)->default('manual')->required(),
            DateTimePicker::make('ends_at')->label('Fin de l’accès')->helperText('Vide = sans limite.')->seconds(false)->native(false)->displayFormat('d/m/Y H:i'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('module_code')
            ->columns([
                TextColumn::make('module.name')->label('Module'),
                TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => WorkspaceModule::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        'active' => 'success', 'trial', 'grace' => 'warning', default => 'danger',
                    }),
                TextColumn::make('source')->label('Origine')->formatStateUsing(fn ($state) => WorkspaceModule::SOURCES[$state] ?? $state),
                TextColumn::make('starts_at')->label('Depuis')->date('d/m/Y'),
                TextColumn::make('ends_at')->label('Jusqu’au')->date('d/m/Y')->placeholder('sans limite'),
            ])
            ->headerActions([
                CreateAction::make()->label('Activer un module')
                    ->using(fn (array $data) => Entitlements::grant(
                        $this->getOwnerRecord(), $data['module_code'], $data['status'], $data['source'],
                        filled($data['ends_at'] ?? null) ? Carbon::parse($data['ends_at']) : null,
                        auth()->user(),
                    )),
            ])
            ->recordActions([
                Action::make('extend')->label('+30 jours')->icon(Heroicon::OutlinedCalendarDays)
                    ->visible(fn (WorkspaceModule $r) => $r->ends_at !== null)
                    ->action(function (WorkspaceModule $r) {
                        $base = $r->ends_at->isFuture() ? $r->ends_at : now();
                        $status = in_array($r->status, ['suspended', 'grace'], true) ? 'active' : $r->status;
                        try {
                            Entitlements::assertAllowed($this->getOwnerRecord(), $r->module_code, $status);
                        } catch (ValidationException $e) {
                            Notification::make()->danger()->title(collect($e->errors())->flatten()->first())->send();

                            return;
                        }
                        $r->update(['ends_at' => $base->copy()->addDays(30), 'status' => $status]);
                        AuditLog::record('modules.changed', auth()->user(), $this->getOwnerRecord());
                    }),
                EditAction::make()->using(function (Model $record, array $data) {
                    Entitlements::assertAllowed($this->getOwnerRecord(), $record->module_code, $data['status']);
                    $record->update(collect($data)->only(['status', 'source', 'ends_at'])->all());
                    AuditLog::record('modules.changed', auth()->user(), $this->getOwnerRecord());

                    return $record;
                }),
            ]);
    }
}
