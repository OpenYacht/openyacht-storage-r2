<?php

declare(strict_types=1);

/**
 * Mirrors the two core-plugin symbols this add-on touches, so the unit
 * lane and PHPStan run without the OpenYacht plugin on the include path.
 * Must match core's src/Media/Storage.php exactly.
 */

namespace OpenYacht\Media {
    if (! interface_exists(Storage::class)) {
        interface Storage
        {
            /**
             * @return string the store-relative path written
             */
            public function write(string $path, string $bytes): string;

            public function url(string $path): string;

            public function exists(string $path): bool;

            public function delete(string $path): bool;

            public function deleteDirectory(string $directory): bool;
        }
    }
}

namespace OpenYacht {
    if (! class_exists(Plugin::class)) {
        final class Plugin
        {
        }
    }
}
