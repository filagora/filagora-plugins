<?php

declare(strict_types=1);

namespace Filagora\Plugins\Services;

use Filagora\Core\Contracts\AccessChecker;
use Filagora\Plugins\Contracts\ArchiveInspector;
use Filagora\Plugins\Contracts\SubmissionPolicy;
use Filagora\Plugins\Enums\ModerationRefusal;
use Filagora\Plugins\Enums\PluginStatus;
use Filagora\Plugins\Enums\ReleaseRefusal;
use Filagora\Plugins\Events\PluginSubmitted;
use Filagora\Plugins\Events\ReleaseFileReplaced;
use Filagora\Plugins\Events\ReleasePublished;
use Filagora\Plugins\Events\ReleaseSubmitted;
use Filagora\Plugins\Exceptions\ModerationRefused;
use Filagora\Plugins\Exceptions\ReleaseRefused;
use Filagora\Plugins\Models\Plugin;
use Filagora\Plugins\Models\PluginRelease;
use Filagora\Plugins\Release\ReleaseExtensions;
use Filagora\Plugins\Release\ReleaseInput;
use Filagora\Plugins\Release\ReleaseStorage;
use Filagora\Plugins\Support\Gates;
use Filagora\Plugins\Support\Models;
use Filagora\Plugins\Support\PluginVersion;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Submitting a new plugin with its first release, and a new release of a plugin that exists.
 * Someone who may publish without review goes live at once on a plugin of their own (a moderator on
 * any plugin); everyone else waits for a moderator, with a limit on how many releases each person
 * may have waiting.
 */
class Releases
{
    public function __construct(
        private readonly SubmissionPolicy $policy,
        private readonly ArchiveInspector $inspector,
        private readonly ReleaseStorage $storage,
        private readonly ReleaseExtensions $extensions,
        private readonly Moderation $moderation,
        private readonly AccessChecker $access,
    ) {}

    /**
     * Submit a new plugin with its first release.
     *
     * @param  array{name: string, plugin_type_id: int, description?: string|null, forum_thread_id?: int|null, github_repository_url?: string|null}  $attributes
     *
     * @throws ReleaseRefused
     */
    public function submitPlugin(Authenticatable $user, array $attributes, ReleaseInput $input): PluginRelease
    {
        $this->assertOpen();

        if (! Models::class('type')::query()->whereKey($attributes['plugin_type_id'])->exists()) {
            throw new ReleaseRefused(ReleaseRefusal::UNKNOWN_TYPE);
        }

        $version = $this->validateVersion(null, $input->version);
        $status = $this->statusFor($user);
        $this->assertRoomToWait($user, $status);
        $this->inspector->assertSafe($input->file->getPathname());
        $extra = $this->extensions->prepare(null, $input, $version);

        $release = $this->persist(function () use ($user, $attributes, $input, $version, $extra, $status): PluginRelease {
            $plugin = Models::class('plugin')::query()->create([
                'name' => $attributes['name'],
                'slug' => $this->uniqueSlug($attributes['name']),
                'plugin_type_id' => $attributes['plugin_type_id'],
                'description' => $attributes['description'] ?? null,
                'forum_thread_id' => $attributes['forum_thread_id'] ?? null,
                'github_repository_url' => $attributes['github_repository_url'] ?? null,
                'owner_id' => $user->getAuthIdentifier(),
                // The plugin is not what is reviewed, its release is: the plugin is public only
                // once it has an active release (see `Visibility`).
                'status' => PluginStatus::ACTIVE,
            ]);

            return $this->createRelease($plugin, $user, $input, $version, $extra, $status);
        });

        $plugin = $release->plugin;
        PluginSubmitted::dispatch($plugin, $release, $user);
        $this->announce($plugin, $release, $user, $status);

        return $release;
    }

    /**
     * Submit a new release of an existing plugin. When releases of it that the submitter may replace
     * are still awaiting review (see `replaceablePendingFor()`), they must agree to that
     * (`supersedePending`); those are then rejected. Other people's stay waiting.
     *
     * @throws ReleaseRefused
     */
    public function submitRelease(Authenticatable $user, Plugin $plugin, ReleaseInput $input): PluginRelease
    {
        $this->assertOpen();

        $pending = $this->replaceablePendingFor($user, $plugin);

        if ($pending->isNotEmpty() && ! $input->supersedePending) {
            throw new ReleaseRefused(
                ReleaseRefusal::PENDING_RELEASES,
                trans_choice('filagora-plugins::releases.supersede.required', $pending->count(), ['versions' => $this->versionList($pending)]),
            );
        }

        $version = $this->validateVersion($plugin, $input->version);
        $status = $this->statusFor($user, $plugin);
        $this->assertRoomToWait($user, $status, $pending);
        $this->inspector->assertSafe($input->file->getPathname());
        $extra = $this->extensions->prepare($plugin, $input, $version);

        $release = $this->persist(function () use ($plugin, $user, $input, $version, $extra, $status, $pending): PluginRelease {
            $release = $this->createRelease($plugin, $user, $input, $version, $extra, $status);

            if ($pending->isNotEmpty()) {
                $this->moderation->supersedePending($plugin, $release, $user);
            }

            return $release;
        });

        $this->announce($plugin, $release, $user, $status);

        return $release;
    }

    /**
     * Put another archive in place of a release's file, for a moderator. The new archive is checked
     * as an upload is, with the release's stored attributes given to the profile extensions as the
     * input's extra values. Version, status and download count stay; the old scan result no longer
     * applies and is let go, and the old file is deleted unless another release still uses it.
     *
     * @throws ModerationRefused
     * @throws ReleaseRefused
     */
    public function replaceFile(Authenticatable $moderator, PluginRelease $release, UploadedFile $file): PluginRelease
    {
        if (! $this->access->allows($moderator, Gates::key(Gates::MODERATE))) {
            throw new ModerationRefused(ModerationRefusal::NOT_PERMITTED);
        }

        // The quarantined file is what the quarantine is about: it stays until that is decided.
        if ($release->isQuarantined()) {
            throw new ModerationRefused(ModerationRefusal::QUARANTINED);
        }

        $plugin = $release->plugin;
        $version = PluginVersion::canonical($release->version) ?? $release->version;
        $this->inspector->assertSafe($file->getPathname());
        $extra = $this->extensions->prepare($plugin, new ReleaseInput($version, $file, extra: $release->getAttributes()), $version);

        $disk = Storage::disk((string) config('filagora-plugins.storage.disk'));
        $oldPath = (string) $release->zip_path;
        $oldChecksum = (string) $release->checksum_sha256;
        $stored = $this->storage->store((string) $plugin->slug, $version, $file);

        try {
            DB::transaction(function () use ($moderator, $plugin, $release, $extra, $stored, $oldChecksum): void {
                $release->forceFill([
                    ...$extra,
                    'zip_path' => $stored['path'],
                    'zip_filename' => $stored['originalFilename'],
                    'latest_security_scan_id' => null,
                ])->save();

                $this->moderation->addNote($plugin, $moderator, __('filagora-plugins::moderation.notes.file_replaced', [
                    'version' => $release->displayVersion(),
                    'old' => $oldChecksum !== '' ? $oldChecksum : '-',
                    'new' => (string) $release->checksum_sha256,
                ]));
            });
        } catch (Throwable $e) {
            $disk->delete($stored['path']);

            throw $e;
        }

        if ($oldPath !== '' && ! Models::class('release')::query()->where('zip_path', $oldPath)->exists()) {
            $disk->delete($oldPath);
        }

        ReleaseFileReplaced::dispatch($plugin, $release, $moderator);

        return $release->refresh();
    }

    /**
     * Check a typed version and answer the form it is stored in. Pass the plugin to refuse a version
     * it already has under another spelling ("1.0.1" and "v1.0.1"); pass the id of a release being
     * edited to leave it out of that check.
     *
     * @throws ReleaseRefused
     */
    public function validateVersion(?Plugin $plugin, string $raw, ?int $ignoringReleaseId = null): string
    {
        $trimmed = trim($raw);

        if (! PluginVersion::isValidSubmission($trimmed)) {
            throw new ReleaseRefused(ReleaseRefusal::INVALID_VERSION);
        }

        $canonical = PluginVersion::canonical($trimmed) ?? $trimmed;

        if ($plugin !== null && $this->hasVersion($plugin, $canonical, $ignoringReleaseId)) {
            throw new ReleaseRefused(ReleaseRefusal::DUPLICATE_VERSION);
        }

        return $canonical;
    }

    /**
     * Releases of the plugin still awaiting review, oldest first.
     *
     * @return Collection<int, PluginRelease>
     */
    public function pendingFor(Plugin $plugin): Collection
    {
        return Models::class('release')::query()
            ->where('plugin_id', $plugin->getKey())
            ->where('status', PluginStatus::MODERATED->value)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * The waiting releases of the plugin that a new release from this person replaces: all of them
     * for the plugin's owner and for a moderator, otherwise only the ones they uploaded.
     *
     * @return Collection<int, PluginRelease>
     */
    public function replaceablePendingFor(Authenticatable $user, Plugin $plugin): Collection
    {
        return $this->pendingFor($plugin)
            ->filter(fn (PluginRelease $release): bool => $this->moderation->mayReplace($user, $plugin, $release))
            ->values();
    }

    /**
     * What a release from this person starts as. Leave the plugin out for a new one. The submission
     * policy says who may publish without review; on a plugin that exists that holds only for its
     * owner and for moderators.
     */
    public function statusFor(?Authenticatable $user, ?Plugin $plugin = null): PluginStatus
    {
        if ($user === null || ! $this->policy->bypassesModeration($user)) {
            return PluginStatus::MODERATED;
        }

        if ($plugin !== null && ! $this->moderation->mayManage($user, $plugin)) {
            return PluginStatus::MODERATED;
        }

        return PluginStatus::ACTIVE;
    }

    /**
     * "v1.0.1, v1.0.2" for a message that names releases.
     *
     * @param  Collection<int, PluginRelease>  $releases
     */
    public function versionList(Collection $releases): string
    {
        return $releases->map(static fn (PluginRelease $release): string => 'v'.$release->displayVersion())->implode(', ');
    }

    private function assertOpen(): void
    {
        if (! config('filagora-plugins.submissions_enabled', true)) {
            throw new ReleaseRefused(ReleaseRefusal::SUBMISSIONS_PAUSED);
        }
    }

    /**
     * @param  Collection<int, PluginRelease>|null  $replaced  Waiting releases this one takes the place of.
     *
     * @throws ReleaseRefused
     */
    private function assertRoomToWait(Authenticatable $user, PluginStatus $status, ?Collection $replaced = null): void
    {
        $limit = (int) config('filagora-plugins.max_pending_releases_per_user', 20);

        if ($status !== PluginStatus::MODERATED || $limit <= 0) {
            return;
        }

        $waiting = Models::class('release')::query()
            ->where('uploaded_by_id', $user->getAuthIdentifier())
            ->where('status', PluginStatus::MODERATED->value)
            ->when($replaced !== null, fn ($query) => $query->whereKeyNot($replaced->map(static fn (PluginRelease $release): mixed => $release->getKey())->all()))
            ->count();

        if ($waiting >= $limit) {
            throw new ReleaseRefused(ReleaseRefusal::TOO_MANY_PENDING, __('filagora-plugins::releases.refusals.too_many_pending', ['count' => $waiting]));
        }
    }

    private function hasVersion(Plugin $plugin, string $canonical, ?int $ignoringReleaseId): bool
    {
        return $plugin->releases()
            ->when($ignoringReleaseId !== null, fn ($query) => $query->whereKeyNot($ignoringReleaseId))
            ->get(['id', 'version'])
            ->contains(fn (PluginRelease $release): bool => PluginVersion::canonical($release->version) === $canonical);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function createRelease(Plugin $plugin, Authenticatable $user, ReleaseInput $input, string $version, array $extra, PluginStatus $status): PluginRelease
    {
        $stored = $this->storage->store((string) $plugin->slug, $version, $input->file);

        try {
            $release = Models::class('release')::query()->create([
                ...$extra,
                'plugin_id' => $plugin->getKey(),
                'uploaded_by_id' => $user->getAuthIdentifier(),
                'version' => $version,
                'internal_version' => null,
                'zip_path' => $stored['path'],
                'zip_filename' => $stored['originalFilename'],
                'changelog' => $input->changelog,
                'status' => $status,
            ]);

            $this->extensions->created($plugin, $release, $input);
        } catch (Throwable $e) {
            Storage::disk((string) config('filagora-plugins.storage.disk'))->delete($stored['path']);

            throw $e;
        }

        return $release->refresh();
    }

    /**
     * @param  \Closure(): PluginRelease  $work
     */
    private function persist(\Closure $work): PluginRelease
    {
        return DB::transaction($work);
    }

    private function announce(Plugin $plugin, PluginRelease $release, Authenticatable $user, PluginStatus $status): void
    {
        ReleaseSubmitted::dispatch($plugin, $release, $user);

        if ($status === PluginStatus::ACTIVE) {
            ReleasePublished::dispatch($plugin, $release, $user);
        }
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'plugin';
        $slug = $base;

        for ($suffix = 1; Models::class('plugin')::query()->where('slug', $slug)->exists(); $suffix++) {
            $slug = sprintf('%s-%d', $base, $suffix);
        }

        return $slug;
    }
}
