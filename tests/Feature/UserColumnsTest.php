<?php

declare(strict_types=1);

use Filagora\Plugins\Enums\PluginStatus;
use Filagora\Plugins\Filament\Resources\PluginReleases\Pages\ListPluginReleases;
use Filagora\Plugins\Filament\Resources\Plugins\Pages\ListPlugins;
use Filagora\Plugins\Models\Plugin;
use Filagora\Plugins\Models\PluginRelease;
use Filagora\Plugins\Tests\Support\TestUser;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    Schema::table('users', fn ($table) => $table->string('username')->nullable());
    Filament::setCurrentPanel('admin');
    actingAs(moderator('Staff'));
});

afterEach(function () {
    Schema::table('users', fn ($table) => $table->dropColumn('username'));
});

function userColumnsPlugin(string $slug, ?int $ownerId = null): Plugin
{
    return Plugin::create(['name' => ucfirst($slug), 'slug' => $slug, 'plugin_type_id' => pluginType()->id, 'owner_id' => $ownerId]);
}

function userColumnsRelease(Plugin $plugin, string $version, ?int $uploaderId = null): PluginRelease
{
    return PluginRelease::create(['plugin_id' => $plugin->id, 'version' => $version, 'zip_path' => "plugins/{$plugin->slug}/{$version}.zip", 'uploaded_by_id' => $uploaderId, 'status' => PluginStatus::ACTIVE])->refresh();
}

it('finds a plugin by its owner username', function () {
    $owner = TestUser::make('Jane Doe');
    $owner->update(['username' => 'janed']);
    $mine = userColumnsPlugin('mine', $owner->id);
    $other = userColumnsPlugin('other');

    Livewire::test(ListPlugins::class)
        ->searchTable('janed')
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$other]);
});

it('finds a release by its uploader username', function () {
    $uploader = TestUser::make('Jane Doe');
    $uploader->update(['username' => 'janed']);
    $plugin = userColumnsPlugin('widget');
    $mine = userColumnsRelease($plugin, '1.0.0', $uploader->id);
    $other = userColumnsRelease($plugin, '2.0.0');

    Livewire::test(ListPluginReleases::class)
        ->searchTable('janed')
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$other]);
});
