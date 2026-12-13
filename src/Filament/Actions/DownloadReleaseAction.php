<?php

declare(strict_types=1);

namespace Filagora\Plugins\Filament\Actions;

use Filagora\Plugins\Models\PluginRelease;
use Filament\Actions\Action;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Downloads a release's archive, offered only while the file is there.
 */
final class DownloadReleaseAction
{
    public static function make(): Action
    {
        $disk = static fn (): string => (string) config('filagora-plugins.storage.disk');

        return Action::make('download')
            ->label(__('filagora-plugins::messages.releases.download'))
            ->icon('heroicon-o-arrow-down-tray')
            ->color('gray')
            ->visible(fn (PluginRelease $record): bool => filled($record->zip_path) && Storage::disk($disk())->exists($record->zip_path))
            ->action(fn (PluginRelease $record): StreamedResponse => Storage::disk($disk())->download($record->zip_path, $record->zip_filename ?: basename($record->zip_path)));
    }
}
