<?php

declare(strict_types=1);

namespace OpenYacht\StorageR2;

use RuntimeException;

/**
 * Thin S3-API client over wp_remote_request — deliberately no AWS SDK, so
 * the add-on stays as dependency-free as the core plugin. Path-style
 * addressing against the account's R2 endpoint; region is R2's "auto".
 */
final class R2Client
{
    public function __construct(private readonly Options $options)
    {
    }

    public function put(string $key, string $bytes, string $contentType): void
    {
        $response = $this->request('PUT', $key, [], $bytes, ['content-type' => $contentType]);

        if ($response['status'] !== 200) {
            throw new RuntimeException("R2 PUT {$key} failed with HTTP {$response['status']}: {$response['body']}");
        }
    }

    public function get(string $key): string
    {
        $response = $this->request('GET', $key);

        if ($response['status'] !== 200) {
            throw new RuntimeException("R2 GET {$key} failed with HTTP {$response['status']}.");
        }

        return $response['body'];
    }

    public function exists(string $key): bool
    {
        return $this->request('HEAD', $key)['status'] === 200;
    }

    /**
     * True when the object is gone — R2 answers 204 whether or not the key
     * existed, matching the local driver's delete-if-present semantics.
     */
    public function delete(string $key): bool
    {
        return in_array($this->request('DELETE', $key)['status'], [204, 404], true);
    }

    /**
     * One ListObjectsV2 page of keys under a prefix.
     *
     * @return array{keys: list<string>, next: ?string}
     */
    public function list(string $prefix, ?string $continuationToken = null): array
    {
        $query = ['list-type' => '2', 'prefix' => $prefix, 'max-keys' => '1000'];

        if ($continuationToken !== null) {
            $query['continuation-token'] = $continuationToken;
        }

        $response = $this->request('GET', '', $query);

        if ($response['status'] !== 200) {
            throw new RuntimeException("R2 list failed with HTTP {$response['status']}: {$response['body']}");
        }

        $xml = simplexml_load_string($response['body']);

        if ($xml === false) {
            throw new RuntimeException('R2 list returned unparseable XML.');
        }

        $keys = [];

        foreach ($xml->Contents as $object) {
            $keys[] = (string) $object->Key;
        }

        return [
            'keys' => $keys,
            'next' => (string) $xml->IsTruncated === 'true' ? (string) $xml->NextContinuationToken : null,
        ];
    }

    /**
     * @param array<string, string> $query
     * @param array<string, string> $extraHeaders lowercase names
     * @return array{status: int, body: string}
     */
    private function request(string $method, string $key, array $query = [], string $body = '', array $extraHeaders = []): array
    {
        $host = $this->options->host();
        $path = '/' . $this->options->bucket . ($key === '' ? '' : '/' . $key);
        $payloadHash = hash('sha256', $body);
        $amzDate = gmdate('Ymd\THis\Z');

        $headers = $extraHeaders + [
            'host' => $host,
            'x-amz-content-sha256' => $payloadHash,
            'x-amz-date' => $amzDate,
        ];

        $signer = new SigV4($this->options->accessKeyId, $this->options->secretAccessKey, 'auto', 's3');
        $headers['authorization'] = $signer->authorization($method, $path, $query, $headers, $payloadHash, $amzDate);

        // The transport derives Host from the URL; sending our copy too
        // would risk a mismatch with what was signed.
        unset($headers['host']);

        $queryString = SigV4::canonicalQuery($query);
        $url = 'https://' . $host . SigV4::encodePath($path) . ($queryString === '' ? '' : '?' . $queryString);

        $response = wp_remote_request($url, [
            'method' => $method,
            'headers' => $headers,
            'body' => $body === '' ? null : $body,
            'timeout' => 30,
            'sslverify' => true,
        ]);

        if (is_wp_error($response)) {
            throw new RuntimeException("R2 request failed: {$response->get_error_message()}");
        }

        return [
            'status' => (int) wp_remote_retrieve_response_code($response),
            'body' => (string) wp_remote_retrieve_body($response),
        ];
    }
}
