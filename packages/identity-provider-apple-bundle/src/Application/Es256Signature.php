<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Application;

use Phil\IdentityProviderAppleBundle\Application\Exception\TeamKeyUnusable;

/**
 * An ECDSA P-256 signature turned from the DER form OpenSSL and most key stores give — a sequence of two integers — to
 * the form JWS carries (RFC 7518, 3.4): R then S, each on 32 bytes.
 */
final readonly class Es256Signature
{
    private const int PART = 32;

    private function __construct()
    {
    }

    /**
     * @throws TeamKeyUnusable when the signature is not a DER sequence of two integers of 32 bytes at most
     */
    public static function fromDer(string $der): string
    {
        $length = \strlen($der);

        if ($length < 8 || "\x30" !== $der[0] || \ord($der[1]) !== $length - 2) {
            throw TeamKeyUnusable::signature();
        }

        [$r, $offset] = self::integer($der, 2);
        [$s, $offset] = self::integer($der, $offset);

        if ($offset !== $length) {
            throw TeamKeyUnusable::signature();
        }

        return $r.$s;
    }

    /**
     * @return array{0: string, 1: int} the integer on 32 bytes, and the offset after it
     */
    private static function integer(string $der, int $offset): array
    {
        if ("\x02" !== ($der[$offset] ?? '')) {
            throw TeamKeyUnusable::signature();
        }

        $size = \ord(($der[$offset + 1] ?? "\x00")[0]);
        $bytes = substr($der, $offset + 2, $size);

        if (0 === $size || \strlen($bytes) !== $size) {
            throw TeamKeyUnusable::signature();
        }

        $bytes = ltrim($bytes, "\x00");

        if (\strlen($bytes) > self::PART) {
            throw TeamKeyUnusable::signature();
        }

        return [str_pad($bytes, self::PART, "\x00", \STR_PAD_LEFT), $offset + 2 + $size];
    }
}
