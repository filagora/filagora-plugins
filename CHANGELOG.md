# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

## [0.7.3] - 2026-12-23

### Added

- A plugin's edit page lists its releases (read only), each opening the release's edit screen.
- A release's list row and edit page link to its plugin.

## [0.7.2] - 2026-12-23

### Changed

- The plugins and releases screens search the owner or uploader by username as well as by name, show the username under the name, and the plugin's owner picker does the same. This applies when the host's users have a `username` column.

### Fixed

- CI installs again: the shared workflows (now `workflows-v2`) ignore the openspout reader advisory PKSA-fzw3-cjhk-3239, which blocked every Filament 5 install.

## [0.7.1] - 2026-12-20

### Fixed

- Uploading a release through the API, and following or unfollowing, work on the author's own plugin while none of its releases is active yet. 0.7.0 answered 404 there, because the plugin is public only once it has an active release.

## [0.7.0] - 2026-12-20

### Changed

- A new plugin is created `active`; only its release waits for review. Approving or rejecting the release is the one decision, so the queue no longer holds a plugin and its release for the same submission, and rejecting a first release no longer leaves the plugin `rejected_final` with no way to add another.
- A plugin is public only once it has an active release (public lists, the type counts and a plugin's page). Its owner and moderators still see it. Search already needed an active release.

## [0.6.7] - 2026-12-20

### Fixed

- A plugin's or type's release documents are synced to the search engine only once the transaction that changed it is done. Queued before then, the job could read the old status and take a newly approved plugin's releases out of the index, so it was missing from search.

## [0.6.6] - 2026-12-13

### Fixed

- A menu (`ActionGroup`) added through `ReleaseScreens::action()` is on each row of the release list again; 0.6.5 moved it to the edit page along with the single actions.

## [0.6.5] - 2026-12-13

### Changed

- A row of the release list offers only edit, approve and reject. Download, and the actions other packages add through `ReleaseScreens::action()`, are now on the release's edit page.

## [0.6.4] - 2026-12-08

### Added

- A moderator can replace the file of a release from its edit page (`Releases::replaceFile()`). The new archive is checked as an upload is, a moderator note records both checksums, and `ReleaseFileReplaced` is dispatched.

## [0.6.3] - 2026-11-30

### Changed

- An upload is refused when its paths cannot all be unpacked: the same file twice (however it is spelled), a file also used as a folder, a name over 255 bytes, or a path over 1024 bytes or 50 levels.

## [0.6.2] - 2026-11-30

### Changed

- A new release replaces other people's waiting releases only when it comes from the plugin's owner or a moderator; anyone else replaces only their own (`Releases::replaceablePendingFor()`, `Moderation::mayReplace()`).
- Publishing without review applies to a plugin one owns; on someone else's plugin only a moderator's release goes live at once. `Releases::statusFor()` takes the plugin.
- Only a release awaiting review can be approved (`ModerationRefusal::NOT_PENDING`), and a quarantined release can only stay quarantined or be rejected until the quarantine is lifted (`ModerationRefusal::QUARANTINED`).
- Each person may have at most `max_pending_releases_per_user` releases waiting for review (20; `ReleaseRefusal::TOO_MANY_PENDING`).
- An update check names at most `routes.api.max_update_checks` plugins (200).
- A quarantine no longer clears an archived release's archive record, so lifting it restores the release to the archive.

## [0.6.1] - 2026-11-29

### Changed

- The archive check reads every entry and applies `archive.max_uncompressed_bytes` to the bytes that come out. An upload is refused (`ReleaseRefusal::UNREADABLE_ENTRY`) when an entry is not the size the archive declares, uses a compression method other than store or deflate, or has a password.

### Added

- `Release\ZipEntries`, which reads the entries of a ZIP under those rules, for other code that unpacks release archives.

## [0.6.0] - 2026-11-18

### Added

- **`ApiChangeMade`, an event for every change made through the JSON API.** Fired once after a plugin is changed, a release is uploaded or moderated, or a plugin is followed or unfollowed, and never for a refused call. It carries what changed (the `ApiChange` enum), the person, the plugin and version, the caller's address, some context (the fields changed, the moderation action) and `tokenId`, so a host can keep an audit trail of which key did what. The package stores nothing.
- **`IdentifiesApiTokens`**, an optional interface beside `ApiUsers` that names the token a request came with. `GuardApiUsers` implements it (Sanctum's `currentAccessToken()`); an `ApiUsers` that does not leaves `tokenId` null. Nothing changes for a binding that ignores it.

## [0.5.1] - 2026-11-18

### Fixed

- The OpenAPI description's `info.version` said `0.4.0`, the package's version when it was written, and went stale at once. It is the API's own version now, `v1`, the last part of the route prefix, and a test holds the two together.

## [0.5.0] - 2026-11-18

### Added

- **An OpenAPI description of the JSON API** (`resources/openapi/filagora-plugins.yaml`, OpenAPI 3.1) covering every route, including the owner and staff changes, with the token abilities, limits, caching headers and error shapes. `OpenApiSpec::path()` returns its location. A test keeps it in step with the registered routes, in both directions.

## [0.4.0] - 2026-11-17

### Added

- **Rate limits on the JSON API.** Reads, update checks and changes are limited separately (`routes.api.throttle`, default 120, 60 and 30 requests a minute; 0 for none), counted per signed-in person or, for a guest, per address, with a 429 and `Retry-After` past the limit. The limiters are named `filagora-plugins-api-read`, `-updates` and `-write`; a host that defines one keeps its own. **Behaviour change:** an API that was open to any rate now refuses callers over these limits; raise or zero them in config if a client needs more.
- **Cache headers on the JSON API's reads** (`routes.api.cache_seconds`, default 60; 0 for off). Every response varies on `Authorization`; a guest's successful read is public with an `ETag` and answers `If-None-Match` with a 304; an answer shown to a signed-in person is private.

## [0.3.3] - 2026-11-14

### Changed

- The licence names Ian Wilson as the copyright holder. No code changes.

## [0.3.2] - 2026-11-13

### Changed

- The README's What it provides section has the same sub-sections as every other Filagora package (Overview, Tables, Commands, Events, Access, Using it). No code changes.

## [0.3.1] - 2026-11-13

### Changed

- The README follows the layout shared by every Filagora package (What it provides, Requirements, Install, Configuration, Extending, Testing, Local development, Licence), so the docs page built from it reads the same as the others. No code changes.

## [0.3.0] - 2026-10-22

### Added

- `ReleaseScreens`: other packages can add columns, filters, row and bulk actions to the release list and
  relation managers to the release edit page.

## [0.2.0] - 2026-10-21

### Added

- Optional download endpoints (`routes.downloads.enabled`) and an optional JSON API (`routes.api.enabled`), both
  off by default: reading the catalogue, an update check, following a plugin, changing a plugin, uploading a
  release and moderating one. A request with a token needs the endpoint's ability and a capability key
  (`routes.api.keys`).
- `ApiUsers` (who is calling and what their token may do; the default reads a guard and `tokenCan()`), `ApiFields`
  and `PluginIdentifiers` for profile packages.
- With `filagora-entitlements`: definitions for the API capability keys.

### Differences from the site this was extracted from

- The update check takes `target` (what the client runs on) instead of a Zen Cart version, and identifies plugins
  by `slug` or `id`; a profile adds the identifiers its clients use.
- The package never reads a token: it asks `ApiUsers`, so Sanctum is not required.
- A guest refused a download gets a 401, for your exception handler to turn into a sign-in, instead of a redirect to a
  login modal, and a download that cannot be served is a 404 instead of a redirect to the plugin page.
- The debug flag that switched off every API access check is not carried over.

## [0.1.0] - 2026-10-20

First release.

### Added

- The six plugin tables (`plugin_types`, `plugins`, `plugin_releases`, `plugin_reports`,
  `plugin_subscriptions`, `plugin_moderator_notes`), their models, the `PluginStatus` and
  `PluginReportStatus` enums, and a schema snapshot that `filagora:adopt` checks.
- Release behaviour on the model: per-plugin `internal_version` numbering, the uploader taken from the
  signed-in user, `approved_at` kept through a quarantine or an archive, and the size, checksum and
  filename filled in from the stored file on `storage.disk`.
- An optional support-thread foreign key (`database/migrations/forums`) and its schema extension,
  registered only when `filagora-forums` is installed.

- The release lifecycle as services: `Releases` (submit a new plugin with its first release, or a release of an
  existing plugin; version rules; waiting releases replaced on request), `Moderation` (approve or reject a plugin or
  release, with notes), `Subscriptions` and `Reports`, with `ReleaseRefused` and `ModerationRefused` carrying a
  reason.
- Contracts to bind: `SubmissionPolicy`, `ArchiveInspector`, `SubscriberPreferences`, and `ReleaseExtension` for
  profile packages.
- An archive check before storage (`ZipArchiveInspector`) and a mend for backslash path separators.
- Events for every step, and default emails read from the language file (switch off with `mail.enabled`).
- The `filagora.plugins.moderate` and `filagora.plugins.auto_publish` abilities, remappable in `gates`.

- `Visibility`: the public, owner and staff views of plugins, types and releases, with entitlement-scoped types
  resolved through the access checker.
- `DownloadAccess` (contract and default), `ReleaseSelection`, and the `Compatibility` contract for a profile
  package that tracks what a release works with.
- With `filagora-search`: the `plugin_releases` index (`ReleaseSearchIndex`), a database fallback that understands
  the filter tree, `PluginSearch` and `PluginRanking`, and a job that keeps release documents right when a plugin
  or type changes.

- Archiving: `Archiving` (plan, archive, restore), the `filagora:plugins:archive-releases` command, `ArchiveGuard` for
  packages that want a release kept, and the `ReleasesArchived` / `ReleasesRestored` events.
- `Visibility::publicReleases($plugin, withArchived: true)` for a page that lists historical builds.

- Four staff screens in a **Plugins** navigation group (plugins, releases, reports, types), a notes panel on each
  plugin, and the moderation, archive and review steps as table actions. All are open to `filagora.plugins.moderate`.
- A privacy contributor (export and erasure), and, with `filagora-entitlements`, definitions for the ability keys and
  for the scopes set on plugin types.

### Differences from the site this was extracted from

- The release screen has no create page and no security-scan, AI-review or quarantine actions: submitting a
  release goes through `Releases`, and the scan actions belong to `filagora-plugins-security`.
- Plugin reports are reviewed with an action (and a note) instead of an edit form, so the reporter's text and the
  review cannot be changed together.
- The unused `navigation_group` setting is gone; the group is registered with core's navigation registry, which a
  host can relabel.

- Archiving keeps the newest release for each *version line of what a release works with* through the
  `Compatibility` contract, rather than for each Zen Cart version line; and a release with an unresolved
  serious security finding is kept through `ArchiveGuard`, which the security package will register.
- Archiving leaves one note per plugin touched (the original planned it but did not do it).

- The access checker decides who may see an entitlement-scoped type, so other access models work too; the
  original resolved the viewer's entitlements and matched scopes with wildcards in the query. The debug flag that
  switched every access check off is not carried over.
- The database search needs every word of the query, as the other engines do; the original matched the whole
  phrase.

- Submissions are refused by the service, not only by a route's middleware, when `submissions_enabled` is false.
- A file that is not a readable ZIP is refused; the original let it through and failed later.
- Two follower and author emails that the original sent from a controller are sent from events, so a host can
  replace them.

- Leaving the archive clears the archive bookkeeping (`status_before_archive`, `archived_at`,
  `archived_by_id`) for every route. The original compared the cast status to a string and so only
  cleared it when the archive service did it by hand.
