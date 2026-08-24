<?php

declare(strict_types=1);

namespace OpenYacht\StorageR2\Tests\Unit;

use OpenYacht\StorageR2\SigV4;
use PHPUnit\Framework\TestCase;

final class SigV4Test extends TestCase
{
    /**
     * AWS's published Signature Version 4 signing example (the GET
     * iam.amazonaws.com ListUsers request) — the canonical cross-check
     * every SigV4 implementation is expected to reproduce byte-for-byte.
     */
    public function testReproducesAwsSigningExample(): void
    {
        $signer = new SigV4('AKIDEXAMPLE', 'wJalrXUtnFEMI/K7MDENG+bPxRfiCYEXAMPLEKEY', 'us-east-1', 'iam');

        $authorization = $signer->authorization(
            'GET',
            '/',
            ['Action' => 'ListUsers', 'Version' => '2010-05-08'],
            [
                'content-type' => 'application/x-www-form-urlencoded; charset=utf-8',
                'host' => 'iam.amazonaws.com',
                'x-amz-date' => '20150830T123600Z',
            ],
            hash('sha256', ''),
            '20150830T123600Z',
        );

        self::assertSame(
            'AWS4-HMAC-SHA256 Credential=AKIDEXAMPLE/20150830/us-east-1/iam/aws4_request, '
            . 'SignedHeaders=content-type;host;x-amz-date, '
            . 'Signature=5d672d79c15b13162d9279b0855cfba6789a8edb4c82c400e06b5924a6f2b5d7',
            $authorization,
        );
    }

    public function testPathEncodingPreservesSlashesAndEncodesSegments(): void
    {
        self::assertSame('/bucket/12/a%20file.webp', SigV4::encodePath('/bucket/12/a file.webp'));
    }

    public function testCanonicalQuerySortsAndEncodes(): void
    {
        self::assertSame(
            'list-type=2&prefix=openyacht%2F12%2F',
            SigV4::canonicalQuery(['prefix' => 'openyacht/12/', 'list-type' => '2']),
        );
    }
}
