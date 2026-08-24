<?php

declare(strict_types=1);

namespace OpenYacht\StorageR2;

/**
 * The add-on's connection settings, one non-autoloaded option. The token
 * should be a bucket-scoped R2 API token (Object Read & Write on the one
 * bucket), not an account-wide key — the description on the settings
 * screen says so too.
 */
final class Options
{
    public const OPTION = 'openyacht_r2_settings';

    public function __construct(
        public readonly string $accountId,
        public readonly string $bucket,
        public readonly string $accessKeyId,
        public readonly string $secretAccessKey,
        public readonly string $publicBaseUrl,
        public readonly string $prefix,
    ) {
    }

    public static function load(): self
    {
        $stored = get_option(self::OPTION, []);
        $stored = is_array($stored) ? $stored : [];
        $value = static fn (string $key): string => isset($stored[$key]) && is_scalar($stored[$key]) ? trim((string) $stored[$key]) : '';

        return new self(
            $value('account_id'),
            $value('bucket'),
            $value('access_key_id'),
            $value('secret_access_key'),
            untrailingslashit($value('public_base_url')),
            trim($value('prefix'), '/'),
        );
    }

    public function isComplete(): bool
    {
        return $this->accountId !== ''
            && $this->bucket !== ''
            && $this->accessKeyId !== ''
            && $this->secretAccessKey !== ''
            && $this->publicBaseUrl !== '';
    }

    public function host(): string
    {
        return "{$this->accountId}.r2.cloudflarestorage.com";
    }

    /**
     * True when a URL points at R2's S3 API endpoint — which answers only
     * signed requests, so it can never serve public image traffic. The
     * public base URL must be the bucket's r2.dev development URL or a
     * connected custom domain instead.
     */
    public static function isApiEndpoint(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return $host === 'r2.cloudflarestorage.com' || str_ends_with($host, '.r2.cloudflarestorage.com');
    }
}
