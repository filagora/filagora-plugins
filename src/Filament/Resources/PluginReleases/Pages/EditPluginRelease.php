<?php

declare(strict_types=1);

namespace Filagora\Plugins\Filament\Resources\PluginReleases\Pages;

use Filagora\Plugins\Filament\Actions\DownloadReleaseAction;
use Filagora\Plugins\Filament\Actions\ModerationActions;
use Filagora\Plugins\Filament\Actions\ReplaceReleaseFileAction;
use Filagora\Plugins\Filament\ReleaseScreens;
use Filagora\Plugins\Filament\Resources\PluginReleases\PluginReleaseResource;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPluginRelease extends EditRecord
{
    protected static string $resource = PluginReleaseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ModerationActions::approveRelease()->after(fn () => $this->refreshFormData(['status'])),
            ModerationActions::rejectRelease()->after(fn () => $this->refreshFormData(['status'])),
            ReplaceReleaseFileAction::make(),
            DownloadReleaseAction::make(),
            ...$this->addedActions(),
            DeleteAction::make(),
        ];
    }

    /**
     * What other packages add, each leaving the form showing the status it left behind: saving the
     * form afterwards would otherwise put the old one back.
     *
     * @return list<Action|ActionGroup>
     */
    private function addedActions(): array
    {
        $actions = app(ReleaseScreens::class)->actions();

        foreach ($actions as $action) {
            foreach ($action instanceof ActionGroup ? $action->getFlatActions() : [$action] as $single) {
                $single->after(function (): void {
                    $this->getRecord()->refresh();
                    $this->refreshFormData(['status']);
                });
            }
        }

        return $actions;
    }
}
