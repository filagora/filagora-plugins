<?php

declare(strict_types=1);

namespace Filagora\Plugins\Release;

use Filagora\Plugins\Contracts\ArchiveInspector;
use Filagora\Plugins\Enums\ReleaseRefusal;
use Filagora\Plugins\Exceptions\ReleaseRefused;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Refuses an upload that is not a ZIP, holds an entry that would escape the folder it is
 * extracted into (zip-slip), has a space in a path, holds paths that cannot all be unpacked (one
 * file twice, a file used as a folder, a name too long or nested too deeply), or would expand to
 * an unreasonable number of files or bytes (a zip bomb). Every entry is read through, so the size
 * limit applies to what really comes out (see `ZipEntries`). Runs on the upload before it is
 * stored. The limits are `filagora-plugins.archive.max_entries` and `max_uncompressed_bytes`.
 */
final class ZipArchiveInspector implements ArchiveInspector
{
    /** What a file system takes for one name, and well inside what it takes for a whole path. */
    private const MAX_NAME_BYTES = 255;

    private const MAX_PATH_BYTES = 1024;

    private const MAX_DEPTH = 50;

    public function assertSafe(string $path): void
    {
        if (! class_exists(ZipArchive::class)) {
            return;
        }

        $zip = new ZipArchive;

        // Read-only, so closing it can never write back to, or delete, the upload.
        if (! is_file($path) || $zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new ReleaseRefused(ReleaseRefusal::NOT_AN_ARCHIVE);
        }

        try {
            $this->assertEntries($zip);
        } finally {
            $zip->close();
        }
    }

    private function assertEntries(ZipArchive $zip): void
    {
        $maxEntries = (int) config('filagora-plugins.archive.max_entries', 5000);
        $maxBytes = (int) config('filagora-plugins.archive.max_uncompressed_bytes', 200 * 1024 * 1024);

        if ($zip->numFiles > $maxEntries) {
            throw new ReleaseRefused(ReleaseRefusal::TOO_MANY_FILES, __('filagora-plugins::releases.refusals.too_many_files', ['count' => $zip->numFiles]));
        }

        $entries = new ZipEntries($zip, $maxBytes);
        $files = [];
        $folders = [];

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = $zip->getNameIndex($index);

            if (is_string($name) && $name !== '') {
                if ($this->escapesExtractionFolder($name)) {
                    throw new ReleaseRefused(ReleaseRefusal::UNSAFE_PATH, __('filagora-plugins::releases.refusals.unsafe_path', ['path' => $name]));
                }

                if (preg_match('/\s/', $name) === 1) {
                    throw new ReleaseRefused(ReleaseRefusal::WHITESPACE_IN_PATH, __('filagora-plugins::releases.refusals.whitespace_in_path', ['path' => $name]));
                }

                $this->assertCanBeUnpacked($name, $files, $folders);
            }

            $entries->read($index);
        }
    }

    /**
     * Whether the entry can be written out beside the ones before it, which are noted in `$files`
     * and `$folders`. A backslash counts as a separator, since it is turned into one when the
     * archive is stored (`ZipSeparatorRepair`).
     *
     * @param  array<string, true>  $files
     * @param  array<string, true>  $folders
     *
     * @throws ReleaseRefused
     */
    private function assertCanBeUnpacked(string $name, array &$files, array &$folders): void
    {
        $normalized = str_replace('\\', '/', $name);
        $isFolder = str_ends_with($normalized, '/');
        $segments = explode('/', $normalized);

        if (! $isFolder && in_array(end($segments), ['', '.'], true)) {
            throw $this->refusedPath('unsafe_path', $name);
        }

        $parts = array_values(array_filter($segments, static fn (string $part): bool => $part !== '' && $part !== '.'));

        if (strlen($normalized) > self::MAX_PATH_BYTES || count($parts) > self::MAX_DEPTH
            || array_any($parts, static fn (string $part): bool => strlen($part) > self::MAX_NAME_BYTES)) {
            throw $this->refusedPath('long_path', $name);
        }

        $path = '';

        foreach ($parts as $index => $part) {
            $path .= ($index === 0 ? '' : '/').$part;
            $isFile = ! $isFolder && $index === count($parts) - 1;

            // A file may appear once, and nothing may be inside it; a folder may be named again.
            if (isset($files[$path]) || ($isFile && isset($folders[$path]))) {
                throw $this->refusedPath('conflicting_path', $name);
            }

            if ($isFile) {
                $files[$path] = true;
            } else {
                $folders[$path] = true;
            }
        }
    }

    private function refusedPath(string $message, string $name): ReleaseRefused
    {
        return new ReleaseRefused(ReleaseRefusal::UNSAFE_PATH, __("filagora-plugins::releases.refusals.{$message}", ['path' => Str::limit($name, 120)]));
    }

    private function escapesExtractionFolder(string $name): bool
    {
        $normalized = str_replace('\\', '/', $name);

        if (str_starts_with($normalized, '/') || preg_match('/^[a-zA-Z]:/', $normalized) === 1) {
            return true;
        }

        return in_array('..', explode('/', $normalized), true);
    }
}
