<?php

declare(strict_types=1);

use Filagora\Plugins\Enums\ModerationRefusal;
use Filagora\Plugins\Enums\PluginStatus;
use Filagora\Plugins\Enums\ReleaseRefusal;
use Filagora\Plugins\Events\ReleaseFileReplaced;
use Filagora\Plugins\Events\ReleasePublished;
use Filagora\Plugins\Events\ReleaseSubmitted;
use Filagora\Plugins\Exceptions\ModerationRefused;
use Filagora\Plugins\Exceptions\ReleaseRefused;
use Filagora\Plugins\Models\PluginModeratorNote;
use Filagora\Plugins\Models\PluginRelease;
use Filagora\Plugins\Services\Releases;
use Filagora\Plugins\Tests\Support\TestUser;
use Filagora\Plugins\Tests\Support\Zips;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    Event::fake([ReleaseFileReplaced::class, ReleaseSubmitted::class, ReleasePublished::class]);
});

function storedRelease(): PluginRelease
{
    $release = livePlugin()->releases->first();
    Storage::disk('local')->put($release->zip_path, 'old archive');
    $release->forceFill(['zip_size' => 11, 'checksum_sha256' => hash('sha256', 'old archive'), 'download_count' => 7, 'latest_security_scan_id' => 5])->saveQuietly();

    return $release;
}

it('puts a new archive in place of a release file', function () {
    $release = storedRelease();
    $oldPath = $release->zip_path;

    $new = app(Releases::class)->replaceFile(moderator(), $release, Zips::make(['widget/new.txt' => 'new'], 'fixed.zip'));

    expect($new->zip_path)->not->toBe($oldPath)
        ->and($new->zip_filename)->toBe('fixed.zip')
        ->and($new->checksum_sha256)->toBe(hash_file('sha256', Storage::disk('local')->path($new->zip_path)))
        ->and($new->zip_size)->toBe(Storage::disk('local')->size($new->zip_path))
        ->and($new->version)->toBe('v1.0.0')
        ->and($new->status)->toBe(PluginStatus::ACTIVE)
        ->and($new->download_count)->toBe(7)
        ->and($new->latest_security_scan_id)->toBeNull()
        ->and(PluginModeratorNote::query()->sole()->note)->toContain(hash('sha256', 'old archive'), $new->checksum_sha256);

    Storage::disk('local')->assertMissing($oldPath);
    Event::assertDispatched(ReleaseFileReplaced::class);
    Event::assertNotDispatched(ReleaseSubmitted::class);
    Event::assertNotDispatched(ReleasePublished::class);
});

it('keeps an old file that another release still uses', function () {
    $release = storedRelease();
    $oldPath = $release->zip_path;
    PluginRelease::create(['plugin_id' => $release->plugin_id, 'version' => 'v0.9.0', 'zip_path' => $oldPath, 'status' => PluginStatus::ACTIVE]);

    app(Releases::class)->replaceFile(moderator(), $release, Zips::make());

    Storage::disk('local')->assertExists($oldPath);
});

it('keeps the current file when the new one is refused', function () {
    $release = storedRelease();
    $path = $release->zip_path;

    expect(fn () => app(Releases::class)->replaceFile(moderator(), $release, UploadedFile::fake()->createWithContent('bad.zip', 'not a zip')))
        ->toThrow(ReleaseRefused::class, ReleaseRefusal::NOT_AN_ARCHIVE->message());

    expect($release->fresh()->zip_path)->toBe($path);
    Storage::disk('local')->assertExists($path);
    Event::assertNotDispatched(ReleaseFileReplaced::class);
});

it('is for moderators only, and not for a quarantined release', function () {
    $release = storedRelease();
    $path = $release->zip_path;

    expect(fn () => app(Releases::class)->replaceFile(TestUser::make('Ada'), $release, Zips::make()))
        ->toThrow(ModerationRefused::class, ModerationRefusal::NOT_PERMITTED->message());

    $release->forceFill(['quarantined_at' => now(), 'status' => PluginStatus::QUARANTINED])->save();

    expect(fn () => app(Releases::class)->replaceFile(moderator(), $release, Zips::make()))
        ->toThrow(ModerationRefused::class, ModerationRefusal::QUARANTINED->message());

    expect($release->fresh()->zip_path)->toBe($path);
});
