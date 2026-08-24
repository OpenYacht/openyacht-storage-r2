<?php

declare(strict_types=1);

namespace OpenYacht\StorageR2\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class OptionsAutoloadTest extends TestCase
{
    /**
     * Project rule (same as core): no plugin option is ever autoloaded.
     * Every update_option()/add_option() in src/ and the main file must
     * pass an explicit non-true autoload argument.
     */
    public function testNoOptionWriteAutoloads(): void
    {
        $root = dirname(__DIR__, 2);
        $files = [$root . '/openyacht-storage-r2.php'];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/src'));

        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        foreach ($files as $path) {
            $code = (string) file_get_contents($path);

            self::assertDoesNotMatchRegularExpression(
                '/\b(?:update_option|add_option)\s*\([^;]*,\s*true\s*\)/s',
                $code,
                $path . ' writes an autoloaded option',
            );

            // Two-arg update_option defaults autoload for new options; require the explicit third argument.
            if (preg_match_all('/\bupdate_option\s*\(([^;]*)\);/sU', $code, $matches) > 0) {
                foreach ($matches[1] as $args) {
                    self::assertGreaterThanOrEqual(
                        2,
                        substr_count($args, ','),
                        $path . ': update_option must pass an explicit autoload argument',
                    );
                }
            }
        }
    }
}
