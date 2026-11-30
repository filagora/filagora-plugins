<?php

declare(strict_types=1);

use Filagora\Plugins\Enums\ModerationAction;
use Filagora\Plugins\Enums\ModerationRefusal;
use Filagora\Plugins\Enums\PluginStatus;
use Filagora\Plugins\Enums\ReleaseRefusal;
use Filagora\Plugins\Events\PluginSubmitted;
use Filagora\Plugins\Events\ReleasePublished;
use Filagora\Plugins\Events\ReleaseRejected;
use Filagora\Plugins\Events\ReleaseSubmitted;
use Filagora\Plugins\Exceptions\ModerationRefused;
use Filagora\Plugins\Exceptions\ReleaseRefused;
use Filagora\Plugins\Filament\Resources\PluginReleases\Pages\EditPluginRelease;
use Filagora\Plugins\Filament\Resources\PluginReleases\Pages\ListPluginReleases;
use Filagora\Plugins\Models\Plugin;
use Filagora\Plugins\Models\PluginRelease;
use Filagora\Plugins\Services\Moderation;
use Filagora\Plugins\Services\Releases;
use Filagora\Plugins\Tests\Support\GrantedKeys;
use Filagora\Plugins\Tests\Support\TestUser;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    Storage::fake('local');
    Notification::fake();
    Event::fake([PluginSubmitted::class, ReleaseSubmitted::class, ReleasePublished::class, ReleaseRejected::class]);
});

function waitingFrom(Plugin $plugin, TestUser $user, string $version): PluginRelease
{
    return addRelease($plugin, $version, PluginStatus::MODERATED, ['uploaded_by_id' => $user->id]);
}

function quarantined(PluginRelease $release): PluginRelease
{
    $release->forceFill(['status_before_quarantine' => $release->status->value, 'status' => PluginStatus::QUARANTINED, 'quarantined_at' => now()])->save();

    return $release;
}

function authorWith(string $name, string $key): TestUser
{
    $user = TestUser::make($name);
    app(GrantedKeys::class)->give($user, $key);

    return $user;
}

// Replacing releases that wait for review

it('lets someone who neither owns the plugin nor moderates replace only their own waiting releases', function () {
    $owner = TestUser::make('Owner');
    $stranger = TestUser::make('Stranger');
    $plugin = livePlugin($owner);
    $ownersRelease = waitingFrom($plugin, $owner, '1.1.0');
    $theirOwn = waitingFrom($plugin, $stranger, '1.2.0');

    $new = app(Releases::class)->submitRelease($stranger, $plugin, releaseInput('1.3.0', supersede: true));

    expect($ownersRelease->fresh()->status)->toBe(PluginStatus::MODERATED)
        ->and($theirOwn->fresh()->status)->toBe(PluginStatus::REJECTED_FINAL)
        ->and($new->status)->toBe(PluginStatus::MODERATED);
});

it('asks nothing of someone with nothing of their own waiting', function () {
    $owner = TestUser::make('Owner');
    $plugin = livePlugin($owner);
    $ownersRelease = waitingFrom($plugin, $owner, '1.1.0');
    $stranger = TestUser::make('Stranger');

    $new = app(Releases::class)->submitRelease($stranger, $plugin, releaseInput('1.2.0'));

    expect($new->status)->toBe(PluginStatus::MODERATED)
        ->and($ownersRelease->fresh()->status)->toBe(PluginStatus::MODERATED)
        ->and(app(Releases::class)->replaceablePendingFor($stranger, $plugin))->toHaveCount(1);
});

it('lets the owner and a moderator replace every waiting release', function (bool $moderates) {
    $owner = TestUser::make('Owner');
    $other = TestUser::make('Other');
    $plugin = livePlugin($owner);
    $fromOther = waitingFrom($plugin, $other, '1.1.0');
    $submitter = $moderates ? moderator() : $owner;

    app(Releases::class)->submitRelease($submitter, $plugin, releaseInput('1.2.0', supersede: true));

    expect($fromOther->fresh()->status)->toBe(PluginStatus::REJECTED_FINAL);
})->with(['the owner' => false, 'a moderator' => true]);

it('holds to the same rule when asked to supersede directly', function () {
    $owner = TestUser::make('Owner');
    $plugin = livePlugin($owner);
    $ownersRelease = waitingFrom($plugin, $owner, '1.1.0');
    $stranger = TestUser::make('Stranger');
    $new = waitingFrom($plugin, $stranger, '1.2.0');

    $superseded = app(Moderation::class)->supersedePending($plugin, $new, $stranger);

    expect($superseded)->toHaveCount(0)->and($ownersRelease->fresh()->status)->toBe(PluginStatus::MODERATED);
});

// Publishing without review

it('publishes without review on a plugin of one\'s own, or for a moderator', function () {
    $trusted = authorWith('Trusted', 'filagora.plugins.auto_publish');
    $own = livePlugin($trusted, slug: 'own');
    $someones = livePlugin(TestUser::make('Owner'), slug: 'theirs');

    expect(app(Releases::class)->submitRelease($trusted, $own, releaseInput('1.1.0'))->status)->toBe(PluginStatus::ACTIVE)
        ->and(app(Releases::class)->submitRelease(moderator(), $someones, releaseInput('1.1.0'))->status)->toBe(PluginStatus::ACTIVE);
});

it('holds an auto-publisher\'s release of someone else\'s plugin for review', function (bool $ownerless) {
    $trusted = authorWith('Trusted', 'filagora.plugins.auto_publish');
    $plugin = livePlugin($ownerless ? null : TestUser::make('Owner'));

    $release = app(Releases::class)->submitRelease($trusted, $plugin, releaseInput('1.1.0'));

    expect($release->status)->toBe(PluginStatus::MODERATED)
        ->and(app(Releases::class)->statusFor($trusted, $plugin))->toBe(PluginStatus::MODERATED)
        ->and(app(Releases::class)->statusFor($trusted))->toBe(PluginStatus::ACTIVE);
    Event::assertNotDispatched(ReleasePublished::class);
})->with(['another owner' => false, 'no owner' => true]);

// Approving

function approvalRefusal(Plugin $plugin, PluginRelease $release): ?ModerationRefusal
{
    try {
        app(Moderation::class)->moderateRelease(moderator('Approver'.uniqid()), $plugin, $release, ModerationAction::APPROVE);
    } catch (ModerationRefused $refused) {
        return $refused->reason;
    }

    return null;
}

it('approves only a release that is waiting for review', function (PluginStatus $status) {
    $plugin = livePlugin(TestUser::make('Owner'));
    $release = addRelease($plugin, '1.1.0', $status);

    expect(approvalRefusal($plugin, $release))->toBe(ModerationRefusal::NOT_PENDING)
        ->and($release->fresh()->status)->toBe($status);
    Event::assertNotDispatched(ReleasePublished::class);
})->with([PluginStatus::ACTIVE, PluginStatus::REJECTED_FINAL, PluginStatus::QUARANTINED, PluginStatus::ARCHIVED]);

it('judges the release as it is now, not as the moderator last saw it', function () {
    $plugin = livePlugin(TestUser::make('Owner'));
    $seen = addRelease($plugin, '1.1.0', PluginStatus::MODERATED);
    quarantined(PluginRelease::query()->findOrFail($seen->id));

    expect(approvalRefusal($plugin, $seen))->toBe(ModerationRefusal::NOT_PENDING)
        ->and($seen->fresh()->status)->toBe(PluginStatus::QUARANTINED);
});

it('keeps a quarantined release hidden whatever tries to change its status', function (PluginStatus $to) {
    $release = quarantined(addRelease(livePlugin(), '1.1.0'));

    expect(fn () => $release->update(['status' => $to]))->toThrow(ModerationRefused::class)
        ->and($release->fresh()->status)->toBe(PluginStatus::QUARANTINED);
})->with([PluginStatus::ACTIVE, PluginStatus::MODERATED, PluginStatus::ARCHIVED]);

it('still lets a quarantined release be rejected, or its quarantine lifted', function () {
    $plugin = livePlugin();
    $rejected = quarantined(addRelease($plugin, '1.1.0'));
    $cleared = quarantined(addRelease($plugin, '1.2.0'));

    app(Moderation::class)->moderateRelease(moderator(), $plugin, $rejected, ModerationAction::REJECT_PERMANENTLY, 'Malicious');
    $cleared->forceFill(['status' => PluginStatus::ACTIVE, 'status_before_quarantine' => null, 'quarantined_at' => null])->save();

    expect($rejected->fresh()->status)->toBe(PluginStatus::REJECTED_FINAL)
        ->and($cleared->fresh()->status)->toBe(PluginStatus::ACTIVE);
});

it('leaves quarantined releases as they are when the screens change statuses', function () {
    Filament::setCurrentPanel('admin');
    actingAs(moderator('Staff'));
    $plugin = livePlugin();
    $held = quarantined(addRelease($plugin, '1.1.0'));
    $waiting = addRelease($plugin, '1.2.0', PluginStatus::MODERATED);

    Livewire::test(ListPluginReleases::class)->callTableBulkAction('changeStatus', [$held, $waiting], ['status' => PluginStatus::ACTIVE->value]);

    expect($held->fresh()->status)->toBe(PluginStatus::QUARANTINED)->and($waiting->fresh()->status)->toBe(PluginStatus::ACTIVE);

    Livewire::test(EditPluginRelease::class, ['record' => $held->getKey()])
        ->assertFormFieldIsDisabled('status')
        ->fillForm(['changelog' => 'Noted'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($held->fresh()->status)->toBe(PluginStatus::QUARANTINED)->and($held->fresh()->changelog)->toBe('Noted');
});

// A limit on what waits

it('limits how many releases one person may have waiting', function () {
    config(['filagora-plugins.max_pending_releases_per_user' => 2]);
    $author = TestUser::make('Ada');
    $plugin = livePlugin($author);
    $releases = app(Releases::class);
    $releases->submitRelease($author, $plugin, releaseInput('1.1.0'));
    $releases->submitRelease($author, livePlugin($author, slug: 'second'), releaseInput('1.1.0'));
    $third = livePlugin($author, slug: 'third');

    $refusal = null;

    try {
        $releases->submitRelease($author, $third, releaseInput('1.1.0'));
    } catch (ReleaseRefused $refused) {
        $refusal = $refused->reason;
    }

    expect($refusal)->toBe(ReleaseRefusal::TOO_MANY_PENDING)
        // Replacing one of their own does not add to what waits.
        ->and($releases->submitRelease($author, $plugin, releaseInput('1.2.0', supersede: true))->status)->toBe(PluginStatus::MODERATED);
});

it('does not limit people who publish without review, and can be switched off', function () {
    config(['filagora-plugins.max_pending_releases_per_user' => 0]);
    $author = TestUser::make('Ada');
    app(Releases::class)->submitRelease($author, livePlugin($author, slug: 'a'), releaseInput('1.1.0'));
    app(Releases::class)->submitRelease($author, livePlugin($author, slug: 'b'), releaseInput('1.1.0'));

    config(['filagora-plugins.max_pending_releases_per_user' => 1]);
    $trusted = authorWith('Trusted', 'filagora.plugins.auto_publish');
    app(Releases::class)->submitPlugin($trusted, ['name' => 'One', 'plugin_type_id' => pluginType()->id], releaseInput());

    expect(app(Releases::class)->submitPlugin($trusted, ['name' => 'Two', 'plugin_type_id' => pluginType()->id], releaseInput())->status)->toBe(PluginStatus::ACTIVE);
});
