<?php

declare(strict_types=1);

namespace Filagora\Plugins\Release;

use Closure;
use Filagora\Plugins\Enums\ReleaseRefusal;
use Filagora\Plugins\Exceptions\ReleaseRefused;
use ZipArchive;

/**
 * Reads the entries of one ZIP and holds them to a limit on the bytes that come out: each entry must
 * be exactly the size the archive declares. Only stored and deflated entries without a password are
 * read.
 *
 * Make one for each pass over an archive: it adds up what it has read.
 */
final class ZipEntries
{
    private const CHUNK_BYTES = 65536;

    private const METHODS = [ZipArchive::CM_STORE, ZipArchive::CM_DEFLATE];

    private int $total = 0;

    public function __construct(private readonly ZipArchive $zip, private readonly int $maxBytes) {}

    /**
     * Read one entry to its end, handing each piece to `$write`. No more is handed over than the
     * entry declares, and no entry is started that would take the total past the limit.
     *
     * @param  (Closure(string): void)|null  $write
     *
     * @throws ReleaseRefused
     */
    public function read(int $index, ?Closure $write = null): void
    {
        $stat = $this->zip->statIndex($index);
        $name = (string) $this->zip->getNameIndex($index);

        if (! is_array($stat) || ! in_array($stat['comp_method'], self::METHODS, true) || $stat['encryption_method'] !== ZipArchive::EM_NONE) {
            throw $this->unreadable($name);
        }

        $declared = $stat['size'];

        if ($declared < 0 || $declared > $this->maxBytes - $this->total) {
            throw new ReleaseRefused(ReleaseRefusal::TOO_LARGE);
        }

        $stream = $this->zip->getStreamIndex($index);

        if ($stream === false) {
            throw $this->unreadable($name);
        }

        $read = 0;

        try {
            while (! feof($stream)) {
                // A damaged entry raises a warning and returns false: it is refused below.
                $chunk = @fread($stream, self::CHUNK_BYTES);

                if ($chunk === false) {
                    throw $this->unreadable($name);
                }

                if ($chunk === '') {
                    break;
                }

                $read += strlen($chunk);

                if ($read > $declared) {
                    throw $this->unreadable($name);
                }

                if ($write !== null) {
                    $write($chunk);
                }
            }
        } finally {
            fclose($stream);
        }

        if ($read !== $declared) {
            throw $this->unreadable($name);
        }

        $this->total += $read;
    }

    private function unreadable(string $name): ReleaseRefused
    {
        return new ReleaseRefused(ReleaseRefusal::UNREADABLE_ENTRY, __('filagora-plugins::releases.refusals.unreadable_entry', ['path' => $name]));
    }
}
