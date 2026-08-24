<?php

declare(strict_types=1);

namespace OpenYacht\StorageR2;

use OpenYacht\Media\Storage;
use RuntimeException;

/**
 * The Storage driver core selects when "Cloudflare R2" is chosen in
 * OpenYacht settings. Store-relative paths (copy-id/hash-size.ext) map to
 * bucket keys under an optional prefix; public URLs come from the bucket's
 * public development URL or a custom domain — serving straight from the
 * S3 endpoint is not a thing R2 offers, so that setting is required.
 */
final class R2Storage implements Storage
{
    private readonly R2Client $client;

    public function __construct(private readonly Options $options)
    {
        if (! $options->isComplete()) {
            throw new RuntimeException('The Cloudflare R2 storage driver is selected but not fully configured. Complete the connection settings under OpenYacht → R2 Storage, or switch media storage back to local.');
        }

        $this->client = new R2Client($options);
    }

    public function write(string $path, string $bytes): string
    {
        $path = $this->sanitize($path);
        $this->client->put($this->key($path), $bytes, self::contentType($path));

        return $path;
    }

    public function read(string $path): string
    {
        return $this->client->get($this->key($this->sanitize($path)));
    }

    public function url(string $path): string
    {
        return $this->options->publicBaseUrl . '/' . $this->key($this->sanitize($path));
    }

    public function exists(string $path): bool
    {
        return $this->client->exists($this->key($this->sanitize($path)));
    }

    public function delete(string $path): bool
    {
        return $this->client->delete($this->key($this->sanitize($path)));
    }

    public function deleteDirectory(string $directory): bool
    {
        $prefix = $this->key($this->sanitize($directory)) . '/';
        $token = null;
        $ok = true;

        do {
            $page = $this->client->list($prefix, $token);

            foreach ($page['keys'] as $key) {
                $ok = $this->client->delete($key) && $ok;
            }

            $token = $page['next'];
        } while ($token !== null);

        return $ok;
    }

    private function key(string $path): string
    {
        return ($this->options->prefix === '' ? '' : $this->options->prefix . '/') . $path;
    }

    /**
     * Same rules as the local driver: store-relative only, no traversal.
     */
    private function sanitize(string $path): string
    {
        $path = ltrim(str_replace('\\', '/', $path), '/');

        if ($path === '' || str_contains($path, '..')) {
            throw new RuntimeException("Invalid media path [{$path}].");
        }

        return $path;
    }

    public static function contentType(string $path): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'webp' => 'image/webp',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'avif' => 'image/avif',
            'pdf' => 'application/pdf',
            default => 'application/octet-stream',
        };
    }
}
