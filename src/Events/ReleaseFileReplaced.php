<?php

declare(strict_types=1);

namespace Filagora\Plugins\Events;

use Filagora\Plugins\Models\Plugin;
use Filagora\Plugins\Models\PluginRelease;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A moderator put another archive in place of a release's file. The release keeps its status, so
 * neither `ReleaseSubmitted` nor `ReleasePublished` follows and followers are not told again. A
 * security scan listens here, and a profile package that prepares a live archive.
 */
final class ReleaseFileReplaced
{
    use Dispatchable;

    public function __construct(
        public readonly Plugin $plugin,
        public readonly PluginRelease $release,
        public readonly Authenticatable $replacedBy,
    ) {}
}
