---
title: Accept plugin uploads
weight: 10
description: Take a new plugin or a new release from your own form, with archive, version and approval rules applied for you.
doc_type: how-to
---

You end up with a form of your own that accepts a new plugin with its first release, or a further release of an existing plugin, and tells the author when something is refused.

## Before you start

- `filagora/filagora-plugins` installed, with its migrations run or adopted.
- At least one plugin type, because a new plugin belongs to one.
- A signed-in user. Each method takes the person acting as an `Authenticatable`.

## Steps

1. Submit a new plugin with its first release:

   ```php
   use Filagora\Plugins\Release\ReleaseInput;
   use Filagora\Plugins\Services\Releases;

   $release = app(Releases::class)->submitPlugin(
       $user,
       ['name' => 'Super Widget', 'plugin_type_id' => $type->id],
       new ReleaseInput('1.0.0', $request->file('zip_file'), changelog: 'First release'),
   );
   ```

2. Submit another release of a plugin that already exists:

   ```php
   $release = app(Releases::class)->submitRelease(
       $user,
       $plugin,
       new ReleaseInput('1.1.0', $request->file('zip_file'), supersedePending: true),
   );
   ```

   A version is two to four numbers with an optional `v`, stored as `v1.0.1`. A plugin refuses a version it already has under another spelling.

3. Handle a refusal. Both methods throw `ReleaseRefused`, which names the form field the problem belongs to:

   ```php
   use Filagora\Plugins\Exceptions\ReleaseRefused;

   try {
       $release = app(Releases::class)->submitRelease($user, $plugin, $input);
   } catch (ReleaseRefused $e) {
       return back()->withErrors([$e->field() => $e->getMessage()]);
   }
   ```

   Typical reasons are a bad version, an archive that fails the checks (it must be a ZIP, with no path that escapes its folder or contains a space, within the size and entry limits), too many waiting releases for this person, or submissions being switched off.

4. Let the author replace waiting releases. If the plugin has waiting releases the submitter may replace, a new upload is refused until they agree. Show them the list from `Releases::replaceablePendingFor($user, $plugin)` and pass `supersedePending: true` once they confirm. Those releases are rejected for good, each with a note.

5. Tell the author what happens next. Someone the access checker allows `filagora.plugins.moderate` or `filagora.plugins.auto_publish` goes live at once on a plugin of their own. Everyone else's release waits for a moderator. Check `$release->status` to say which. Bind your own `SubmissionPolicy` to decide another way.

## Check it worked

The release appears on the plugin with its status, either live or waiting. The `PluginSubmitted` or `ReleaseSubmitted` event fires, and with the default emails on, the author gets a receipt.

## Related

- [Moderate releases](/docs/packages/plugins/moderate-releases/)
- [Turn on downloads and the JSON API](/docs/packages/plugins/turn-on-downloads-and-the-api/)
- [Plugins package reference](/docs/packages/plugins/)
