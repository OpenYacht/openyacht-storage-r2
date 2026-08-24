<?php

declare(strict_types=1);

namespace OpenYacht\StorageR2\Tests\Unit;

use OpenYacht\StorageR2\Options;
use OpenYacht\StorageR2\R2Storage;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class R2StorageTest extends TestCase
{
    private function options(string $prefix = 'openyacht'): Options
    {
        return new Options(
            'abc123abc123abc123abc123abc123ab',
            'media',
            'key-id',
            'secret',
            'https://pub-example.r2.dev',
            $prefix,
        );
    }

    public function testRefusesIncompleteConfiguration(): void
    {
        $this->expectException(RuntimeException::class);

        new R2Storage(new Options('', '', '', '', '', ''));
    }

    public function testUrlJoinsPublicBaseAndPrefix(): void
    {
        $storage = new R2Storage($this->options());

        self::assertSame('https://pub-example.r2.dev/openyacht/12/abc-960.webp', $storage->url('12/abc-960.webp'));
    }

    public function testUrlWithoutPrefix(): void
    {
        $storage = new R2Storage($this->options(''));

        self::assertSame('https://pub-example.r2.dev/12/abc-960.webp', $storage->url('12/abc-960.webp'));
    }

    public function testRejectsTraversalPaths(): void
    {
        $this->expectException(RuntimeException::class);

        (new R2Storage($this->options()))->url('../secrets.txt');
    }

    public function testRecognisesTheApiEndpointMasqueradingAsPublicUrl(): void
    {
        self::assertTrue(Options::isApiEndpoint('https://0d8228d9562e20c2c76e66d9e399b61b.r2.cloudflarestorage.com/openyacht-wordpress'));
        self::assertTrue(Options::isApiEndpoint('https://r2.cloudflarestorage.com/bucket'));
        self::assertFalse(Options::isApiEndpoint('https://pub-1234abcd.r2.dev'));
        self::assertFalse(Options::isApiEndpoint('https://media.example.com'));
        self::assertFalse(Options::isApiEndpoint('https://evil-r2.cloudflarestorage.com.example.com'));
    }

    public function testContentTypesForRenditionAndDocumentExtensions(): void
    {
        self::assertSame('image/webp', R2Storage::contentType('12/abc-960.webp'));
        self::assertSame('image/jpeg', R2Storage::contentType('photo.JPG'));
        self::assertSame('application/pdf', R2Storage::contentType('12/layout.pdf'));
        self::assertSame('application/octet-stream', R2Storage::contentType('12/mystery.bin'));
    }
}
