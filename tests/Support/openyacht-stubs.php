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

            /**
             * The stored bytes; throws when the file is absent. Exists so one
             * driver can be migrated into another (`wp openyacht media migrate`).
             */
            public function read(string $path): string;

            public function url(string $path): string;

            public function exists(string $path): bool;

            public function delete(string $path): bool;

            public function deleteDirectory(string $directory): bool;
        }
    }
}

namespace OpenYacht\Media {
    if (! class_exists(StorageFactory::class)) {
        final class StorageFactory
        {
            /** @return array<string, array{label: string, factory: callable(): Storage}> */
            public static function drivers(): array
            {
                return [];
            }

            public static function make(): Storage
            {
                throw new \RuntimeException('stub');
            }

            public static function makeFor(string $name): Storage
            {
                throw new \RuntimeException('stub');
            }
        }
    }

    if (! class_exists(Migrator::class)) {
        final class Migrator
        {
            public function __construct(
                private readonly \OpenYacht\Federation\CopyRepository $copies,
                private readonly \OpenYacht\Federation\CopyMediaRepository $media,
            ) {
            }

            /** @return array{copied: int, skipped: int, failures: array<string, string>} */
            public function migrate(Storage $from, Storage $to, bool $dryRun = false): array
            {
                return ['copied' => 0, 'skipped' => 0, 'failures' => []];
            }

            public function deleteSource(Storage $from, Storage $to): int
            {
                return 0;
            }
        }
    }
}

namespace OpenYacht\Federation {
    if (! interface_exists(CopyRepository::class)) {
        interface CopyRepository
        {
        }
    }

    if (! interface_exists(CopyMediaRepository::class)) {
        interface CopyMediaRepository
        {
        }
    }
}

namespace OpenYacht\Admin {
    if (! class_exists(Settings::class)) {
        final class Settings
        {
            public const OPTION = 'openyacht_settings';

            public static function get(string $key): string|bool|null
            {
                return null;
            }
        }
    }
}

namespace OpenYacht {
    if (! class_exists(Plugin::class)) {
        final class Plugin
        {
        }
    }

    if (! class_exists(Services::class)) {
        final class Services
        {
            public static function copies(): Federation\CopyRepository
            {
                throw new \RuntimeException('stub');
            }

            public static function copyMedia(): Federation\CopyMediaRepository
            {
                throw new \RuntimeException('stub');
            }
        }
    }
}
