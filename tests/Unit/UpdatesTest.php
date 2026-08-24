<?php

declare(strict_types=1);

namespace OpenYacht\StorageR2\Tests\Unit;

use OpenYacht\StorageR2\Updates;
use PHPUnit\Framework\TestCase;

final class UpdatesTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function release(array $overrides = []): array
    {
        return array_merge([
            'tag_name' => 'v0.2.0',
            'draft' => false,
            'prerelease' => false,
            'html_url' => 'https://github.com/OpenYacht/openyacht-storage-r2/releases/tag/v0.2.0',
            'body' => 'Adds things.',
            'published_at' => '2026-08-24T12:00:00Z',
            'assets' => [
                ['name' => 'openyacht-storage-r2-0.2.0.zip', 'browser_download_url' => 'https://github.com/OpenYacht/openyacht-storage-r2/releases/download/v0.2.0/openyacht-storage-r2-0.2.0.zip'],
            ],
        ], $overrides);
    }

    public function testParsesReleaseAndStripsTagPrefix(): void
    {
        $update = Updates::releaseToUpdate($this->release());

        self::assertNotNull($update);
        self::assertSame('0.2.0', $update['version']);
        self::assertSame('https://github.com/OpenYacht/openyacht-storage-r2/releases/download/v0.2.0/openyacht-storage-r2-0.2.0.zip', $update['package']);
    }

    public function testRejectsDraftPrereleaseAndBadTags(): void
    {
        self::assertNull(Updates::releaseToUpdate($this->release(['draft' => true])));
        self::assertNull(Updates::releaseToUpdate($this->release(['prerelease' => true])));
        self::assertNull(Updates::releaseToUpdate($this->release(['tag_name' => 'nightly'])));
    }

    public function testRejectsReleaseMissingItsBuildAsset(): void
    {
        $wrongName = $this->release(['assets' => [
            ['name' => 'openyacht-0.2.0.zip', 'browser_download_url' => 'https://example.com/openyacht-0.2.0.zip'],
        ]]);

        self::assertNull(Updates::releaseToUpdate($wrongName));
        self::assertNull(Updates::releaseToUpdate($this->release(['assets' => []])));
    }
}
