<?php

declare(strict_types=1);

use Filagora\Plugins\Enums\ReleaseRefusal;
use Filagora\Plugins\Exceptions\ReleaseRefused;
use Filagora\Plugins\Release\ZipArchiveInspector;
use Filagora\Plugins\Tests\Support\Zips;

/**
 * An archive that cannot be unpacked as it stands, one file and folder for each entry, cannot be
 * checked, so it is not accepted.
 *
 * @param  list<string>  $names
 */
function inspect(array $names): ?ReleaseRefusal
{
    try {
        (new ZipArchiveInspector)->assertSafe(Zips::make(array_fill_keys($names, 'x'))->getPathname());
    } catch (ReleaseRefused $refused) {
        return $refused->reason;
    }

    return null;
}

it('refuses paths that cannot all be unpacked', function (array $names) {
    expect(inspect($names))->toBe(ReleaseRefusal::UNSAFE_PATH);
})->with([
    'a file used as a folder' => [['widget/a', 'widget/a/b.php']],
    'a folder written over by a file' => [['widget/a/b.php', 'widget/a']],
    'one file spelled two ways' => [['widget/a.php', 'widget//a.php']],
    'one file spelled with a dot folder' => [['widget/a.php', 'widget/./a.php']],
    'one file spelled with a backslash' => [['widget/a.php', 'widget\\a.php']],
    'a file used as a folder through a backslash' => [['widget/a', 'widget\\a\\b.php']],
    'a file named as the folder itself' => [['widget/.']],
    'a name too long for a file system' => [['widget/'.str_repeat('a', 256).'.php']],
    'a path too long for a file system' => [[str_repeat(str_repeat('a', 200).'/', 6).'a.php']],
    'folders nested too deeply' => [[str_repeat('a/', 60).'a.php']],
]);

it('accepts ordinary paths', function (array $names) {
    expect(inspect($names))->toBeNull();
})->with([
    'files in folders' => [['widget/a.php', 'widget/inc/a.php', 'widget/inc/b.php', 'readme.txt']],
    'a leading dot folder' => [['./widget/a.php']],
    'a long name that fits' => [['widget/'.str_repeat('a', 251).'.php']],
    'deep but reasonable' => [[str_repeat('a/', 30).'a.php']],
    'names that only differ by case' => [['widget/A.php', 'widget/a.php']],
]);

it('accepts folder entries beside the files in them', function () {
    $path = Zips::make(['widget/inc/a.php' => 'x'])->getPathname();
    $zip = new ZipArchive;
    $zip->open($path);
    $zip->addEmptyDir('widget');
    $zip->addEmptyDir('widget/inc');
    $zip->close();

    (new ZipArchiveInspector)->assertSafe($path);
})->throwsNoExceptions();

it('names the path it refused, cut short', function () {
    $path = Zips::make(['widget/'.str_repeat('a', 2000) => 'x'])->getPathname();

    expect(fn () => (new ZipArchiveInspector)->assertSafe($path))
        ->toThrow(fn (ReleaseRefused $e) => str_contains($e->getMessage(), 'widget/aaa') && strlen($e->getMessage()) < 400);
});
