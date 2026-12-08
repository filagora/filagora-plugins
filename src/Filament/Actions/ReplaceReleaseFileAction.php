<?php

declare(strict_types=1);

namespace Filagora\Plugins\Filament\Actions;

use Filagora\Plugins\Exceptions\ModerationRefused;
use Filagora\Plugins\Exceptions\ReleaseRefused;
use Filagora\Plugins\Models\PluginRelease;
use Filagora\Plugins\Services\Releases;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Uploads another archive for a release that exists.
 */
final class ReplaceReleaseFileAction
{
    public static function make(): Action
    {
        return Action::make('replaceFile')
            ->label(__('filagora-plugins::messages.releases.replace_file'))
            ->icon('heroicon-o-arrow-up-tray')
            ->color('gray')
            ->visible(fn (PluginRelease $record): bool => ! $record->isQuarantined())
            ->modalDescription(__('filagora-plugins::messages.releases.replace_file_help'))
            ->modalSubmitActionLabel(__('filagora-plugins::messages.releases.replace_file'))
            ->schema([
                FileUpload::make('zip_file')
                    ->label(__('filagora-plugins::messages.releases.file'))
                    ->acceptedFileTypes(['application/zip', 'application/x-zip-compressed', 'multipart/x-zip'])
                    ->maxSize((int) config('filagora-plugins.api.max_upload_kb', 102400))
                    // Left in the temporary upload: the service checks it and stores it itself.
                    ->storeFiles(false)
                    ->required(),
            ])
            ->action(function (Action $action, PluginRelease $record, array $data): void {
                $user = auth()->user();

                if (! $user instanceof Authenticatable) {
                    return;
                }

                try {
                    app(Releases::class)->replaceFile($user, $record, $data['zip_file']);
                } catch (ReleaseRefused|ModerationRefused $refused) {
                    Notification::make()->title($refused->getMessage())->danger()->send();

                    // The dialog stays open, so another file can be chosen.
                    $action->halt();
                }

                Notification::make()->title(__('filagora-plugins::messages.releases.file_replaced'))->success()->send();
            });
    }
}
