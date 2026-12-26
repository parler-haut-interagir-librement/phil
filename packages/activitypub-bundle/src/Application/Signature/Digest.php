<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application\Signature;

/**
 * The `Digest` header of RFC 3230 that binds a signature to the body, in the SHA-256 form every server sends.
 */
final readonly class Digest
{
    private function __construct()
    {
    }

    public static function of(string $body): string
    {
        return 'SHA-256='.sodium_bin2base64(hash('sha256', $body, true), \SODIUM_BASE64_VARIANT_ORIGINAL);
    }
}
