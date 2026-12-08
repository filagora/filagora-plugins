---
title: Moderate releases
weight: 20
description: Approve or reject waiting releases from your own pages, and react to each outcome with the package's events.
doc_type: how-to
---

You end up with moderators approving or rejecting waiting releases, and your code reacting when a release goes live or is refused.

## Before you start

- `filagora/filagora-plugins` installed.
- Moderators hold `filagora.plugins.moderate`. You can remap the key in `filagora-plugins.gates`.

## Steps

1. Approve or reject a release with the `Moderation` service:

   ```php
   use Filagora\Plugins\Enums\ModerationAction;
   use Filagora\Plugins\Services\Moderation;

   $moderation = app(Moderation::class);

   $moderation->moderateRelease($moderator, $plugin, $release, ModerationAction::APPROVE);

   $moderation->moderateRelease(
       $moderator,
       $plugin,
       $release,
       ModerationAction::REJECT_PERMANENTLY,
       'The archive contains a second copy of the plugin.',
   );
   ```

   A rejection needs a note, and the note is left on the plugin. Approval applies only to a release awaiting review. A quarantined release stays hidden whatever edits it, and until the quarantine is lifted it can only be rejected.

2. Moderate a whole plugin the same way with `moderatePlugin()`. Approving the first release of a plugin that is still awaiting review approves the plugin too.

3. React to the outcome. The events carry what you need:

   ```php
   use Filagora\Plugins\Events\ReleasePublished;
   use Illuminate\Support\Facades\Event;

   Event::listen(ReleasePublished::class, function (ReleasePublished $event) {
       // The release is now active. $event->moderator is set only when a moderator approved it.
   });
   ```

   Listen to `ReleaseRejected` for a refusal, `PluginModerated` for a plugin decision, and `SubscribersToNotify` for the people who follow the plugin and want to hear about a new release.

4. Choose who sends the emails. The defaults (receipts, approvals, rejections, a note to followers, reports) read their words from `resources/lang/en/notifications.php` and link to the route named in `routes.plugin`. To send your own, set `mail.enabled` to `false` in `config/filagora-plugins.php` and listen to the events. `mail.support_email` is told of new submissions and reports.

5. Pause everything if you need to. Setting `submissions_enabled` to `false` refuses every new plugin and release.

## Replace a release's file

A moderator can put another ZIP in place of a release's file with **Replace file** on the release's edit page, or with `Releases::replaceFile($moderator, $release, $file)`. The version, status and download count stay, followers are not told, and the old file is deleted unless another release uses it. A quarantined release is refused.

The new file is checked as an upload is, and `ReleaseFileReplaced` fires instead of `ReleaseSubmitted` or `ReleasePublished`. Listen to it if your code prepares or scans archives.

The dashboard upload goes through Livewire, which limits temporary uploads to 12 MB unless you raise `livewire.temporary_file_upload.rules`.


After approval the release is active and `ReleasePublished` fires. After rejection the release is refused for good and the note shows on the plugin.

## Related

- [Accept plugin uploads](/docs/packages/plugins/accept-plugin-uploads/)
- [Plugins package reference](/docs/packages/plugins/)
