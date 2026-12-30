<?php
declare(strict_types = 1);

namespace Slothsoft\Server\DanielSchulz\Assets;

use Slothsoft\Core\FileSystem;
use Slothsoft\Core\ServerEnvironment;

final class BuildDirectory {

    /** @return array<string, string> Project names mapped to absolute paths. */
    public static function projects(): array {
        return iterator_to_array(self::directories(ServerEnvironment::getDataDirectory() . '/builds'));
    }

    /** @return iterable<string, string> Directory names mapped to absolute paths. */
    public static function directories(string $root): iterable {
        if (! is_dir($root) || is_link($root) || ! is_readable($root)) {
            return;
        }

        foreach (FileSystem::scanDir($root, FileSystem::SCANDIR_FILEINFO | FileSystem::SCANDIR_EXCLUDE_HIDDEN) as $entry) {
            if ($entry->isDir() && ! $entry->isLink() && $entry->isReadable()) {
                yield $entry->getFilename() => $entry->getPathname();
            }
        }
    }
}
