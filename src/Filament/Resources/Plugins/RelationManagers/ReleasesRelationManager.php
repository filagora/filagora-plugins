<?php

declare(strict_types=1);

namespace Filagora\Plugins\Filament\Resources\Plugins\RelationManagers;

use Filagora\Plugins\Enums\PluginStatus;
use Filagora\Plugins\Filament\Resources\PluginReleases\PluginReleaseResource;
use Filagora\Plugins\Filament\UserColumns;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * The releases of a plugin, newest first, each opening its own edit screen.
 */
class ReleasesRelationManager extends RelationManager
{
    protected static string $relationship = 'releases';

    protected static ?string $recordTitleAttribute = 'version';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('filagora-plugins::messages.plugins.releases');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->recordUrl(fn (Model $record): string => PluginReleaseResource::getUrl('edit', ['record' => $record]))
            ->columns([
                TextColumn::make('version')->searchable(),
                UserColumns::column('uploadedBy', __('filagora-plugins::messages.releases.uploader')),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (PluginStatus|string $state): string => ($state instanceof PluginStatus ? $state : PluginStatus::from($state))->label())
                    ->color(fn (PluginStatus|string $state): string => ($state instanceof PluginStatus ? $state : PluginStatus::from($state))->color())
                    ->sortable(),
                TextColumn::make('download_count')->numeric()->sortable(),
                TextColumn::make('created_at')->dateTime()->sortable(),
            ]);
    }
}
