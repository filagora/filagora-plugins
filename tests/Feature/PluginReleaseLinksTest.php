<?php

declare(strict_types=1);

use Filagora\Plugins\Enums\PluginStatus;
use Filagora\Plugins\Filament\Resources\PluginReleases\Pages\EditPluginRelease;
use Filagora\Plugins\Filament\Resources\PluginReleases\Pages\ListPluginReleases;
use Filagora\Plugins\Filament\Resources\PluginReleases\PluginReleaseResource;
use Filagora\Plugins\Filament\Resources\Plugins\Pages\EditPlugin;
use Filagora\Plugins\Filament\Resources\Plugins\PluginResource;
use Filagora\Plugins\Filament\Resources\Plugins\RelationManagers\ReleasesRelationManager;
use Filagora\Plugins\Models\Plugin;
use Filagora\Plugins\Models\PluginRelease;
use Filament\Facades\Filament;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    actingAs(moderator('Staff'));
});

function linkedPlugin(string $slug): Plugin
{
    return Plugin::create(['name' => ucfirst($slug), 'slug' => $slug, 'plugin_type_id' => pluginType()->id]);
}

function linkedRelease(Plugin $plugin, string $version): PluginRelease
{
    return PluginRelease::create(['plugin_id' => $plugin->id, 'version' => $version, 'zip_path' => "plugins/{$plugin->slug}/{$version}.zip", 'status' => PluginStatus::ACTIVE])->refresh();
}

it('lists a plugin\'s own releases on its edit page, each linking to the release', function () {
    $plugin = linkedPlugin('widget');
    $mine = linkedRelease($plugin, '1.0.0');
    $other = linkedRelease(linkedPlugin('gadget'), '9.9.9');

    expect(PluginResource::getRelations())->toContain(ReleasesRelationManager::class);

    Livewire::test(ReleasesRelationManager::class, ['ownerRecord' => $plugin, 'pageClass' => EditPlugin::class])
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$other])
        ->assertSee(PluginReleaseResource::getUrl('edit', ['record' => $mine]));
});

it('links a release to its plugin from the list and the edit page', function () {
    $release = linkedRelease(linkedPlugin('widget'), '1.0.0');
    $url = PluginResource::getUrl('edit', ['record' => $release->plugin]);

    Livewire::test(ListPluginReleases::class)->assertSee($url);
    Livewire::test(EditPluginRelease::class, ['record' => $release->getKey()])->assertSee($url);
});
