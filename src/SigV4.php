<?php

declare(strict_types=1);

namespace OpenYacht\StorageR2;

/**
 * AWS Signature Version 4, the header-based variant — all R2's S3 API
 * needs. Pure string-in/string-out so the unit lane can pin it to AWS's
 * published signing example without WordPress or a network.
 */
final class SigV4
{
    public function __construct(
        private readonly string $accessKeyId,
        private readonly string $secretAccessKey,
        private readonly string $region,
        private readonly string $service,
    ) {
    }

    /**
     * The Authorization header value for a request. Headers must already
     * include host and any x-amz-* headers being sent — every header given
     * here is signed.
     *
     * @param array<string, string> $query   decoded key => value pairs
     * @param array<string, string> $headers name => value, any case
     */
    public function authorization(string $method, string $path, array $query, array $headers, string $payloadHash, string $amzDate): string
    {
        $canonicalHeaders = [];

        foreach ($headers as $name => $value) {
            $canonicalHeaders[strtolower($name)] = trim(preg_replace('/\s+/', ' ', $value) ?? $value);
        }

        ksort($canonicalHeaders, SORT_STRING);
        $signedHeaders = implode(';', array_keys($canonicalHeaders));

        $canonicalRequest = implode("\n", [
            strtoupper($method),
            self::encodePath($path),
            self::canonicalQuery($query),
            implode('', array_map(
                static fn (string $name, string $value): string => "{$name}:{$value}\n",
                array_keys($canonicalHeaders),
                $canonicalHeaders,
            )),
            $signedHeaders,
            $payloadHash,
        ]);

        $date = substr($amzDate, 0, 8);
        $scope = "{$date}/{$this->region}/{$this->service}/aws4_request";
        $stringToSign = "AWS4-HMAC-SHA256\n{$amzDate}\n{$scope}\n" . hash('sha256', $canonicalRequest);

        $key = hash_hmac('sha256', $date, 'AWS4' . $this->secretAccessKey, true);
        $key = hash_hmac('sha256', $this->region, $key, true);
        $key = hash_hmac('sha256', $this->service, $key, true);
        $key = hash_hmac('sha256', 'aws4_request', $key, true);
        $signature = hash_hmac('sha256', $stringToSign, $key);

        return "AWS4-HMAC-SHA256 Credential={$this->accessKeyId}/{$scope}, SignedHeaders={$signedHeaders}, Signature={$signature}";
    }

    /**
     * Segment-wise RFC 3986 encoding, slashes preserved.
     */
    public static function encodePath(string $path): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $path)));
    }

    /**
     * @param array<string, string> $query
     */
    public static function canonicalQuery(array $query): string
    {
        ksort($query, SORT_STRING);

        return implode('&', array_map(
            static fn (string $name, string $value): string => rawurlencode($name) . '=' . rawurlencode($value),
            array_keys($query),
            $query,
        ));
    }
}
