<?php

declare(strict_types=1);

namespace Filagora\Plugins\Filament\Resources\PluginReleases\Tables;

use Filagora\Plugins\Archiving\Archiving;
use Filagora\Plugins\Enums\PluginStatus;
use Filagora\Plugins\Exceptions\ModerationRefused;
use Filagora\Plugins\Filament\Actions\ModerationActions;
use Filagora\Plugins\Filament\ReleaseScreens;
use Filagora\Plugins\Filament\Resources\Plugins\PluginResource;
use Filagora\Plugins\Filament\UserColumns;
use Filagora\Plugins\Models\PluginRelease;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class PluginReleasesTable
{
    public static function configure(Table $table): Table
    {
        $screens = app(ReleaseScreens::class);

        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('plugin.name')
                    ->label(__('filagora-plugins::messages.releases.plugin'))
                    ->searchable()
                    ->url(fn (PluginRelease $record): ?string => $record->plugin === null ? null : PluginResource::getUrl('edit', ['record' => $record->plugin])),
                TextColumn::make('version')->searchable(),
                UserColumns::column('uploadedBy', __('filagora-plugins::messages.releases.uploader')),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (PluginStatus|string $state): string => ($state instanceof PluginStatus ? $state : PluginStatus::from($state))->label())
                    ->color(fn (PluginStatus|string $state): string => ($state instanceof PluginStatus ? $state : PluginStatus::from($state))->color())
                    ->sortable(),
                TextColumn::make('download_count')->numeric()->sortable()->toggleable(),
                TextColumn::make('created_at')->dateTime()->sortable(),
                TextColumn::make('archived_at')->dateTime()->placeholder('-')->sortable()->toggleable(isToggledHiddenByDefault: true),
                ...$screens->columns(),
            ])
            ->filters([
                SelectFilter::make('status')->options(PluginStatus::options()),
                ...$screens->filters(),
            ])
            ->recordActions([
                EditAction::make(),
                ModerationActions::approveRelease(),
                ModerationActions::rejectRelease(),
                // A menu another package adds takes one place on the row; its single actions stay on the edit page.
                ...array_values(array_filter($screens->actions(), static fn (Action|ActionGroup $action): bool => $action instanceof ActionGroup)),
            ])
            ->recordActionsPosition(RecordActionsPosition::BeforeCells)
            ->toolbarActions([
                BulkActionGroup::make([
                    ...$screens->bulkActions(),
                    BulkAction::make('changeStatus')
                        ->label(__('filagora-plugins::messages.change_status'))
                        ->schema([Select::make('status')->options(PluginStatus::directlySettableOptions())->required()])
                        ->action(function (Collection $records, array $data): void {
                            $refused = 0;

                            foreach ($records as $release) {
                                try {
                                    $release->update(['status' => $data['status']]);
                                } catch (ModerationRefused) {
                                    $refused++;
                                }
                            }

                            if ($refused > 0) {
                                Notification::make()
                                    ->title(trans_choice('filagora-plugins::messages.releases.quarantined_kept', $refused, ['count' => $refused]))
                                    ->warning()
                                    ->send();
                            }
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('archive')
                        ->label(__('filagora-plugins::messages.releases.archive'))
                        ->icon('heroicon-o-archive-box')
                        ->requiresConfirmation()
                        ->modalDescription(__('filagora-plugins::messages.releases.archive_help'))
                        ->action(function (Collection $records): void {
                            $result = app(Archiving::class)->archive($records->pluck('id')->map(static fn ($id): int => (int) $id)->all(), auth()->user());

                            Notification::make()
                                ->success()
                                ->title(__('filagora-plugins::messages.releases.archived', ['count' => $result['archived']]))
                                ->body($result['kept_back'] > 0 ? __('filagora-plugins::messages.releases.kept_back', ['count' => $result['kept_back']]) : null)
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('restore')
                        ->label(__('filagora-plugins::messages.releases.restore'))
                        ->icon('heroicon-o-arrow-uturn-left')
                        ->requiresConfirmation()
                        ->action(function (Collection $records): void {
                            $count = app(Archiving::class)->restore($records->pluck('id')->map(static fn ($id): int => (int) $id)->all());

                            Notification::make()->success()->title(__('filagora-plugins::messages.releases.restored', ['count' => $count]))->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
