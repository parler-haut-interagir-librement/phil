<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Domain\Signing;

/**
 * The secret of a signer's link: 256 random bits, written in unpadded base64url. Only its SHA-256 is stored, so the
 * table of signers opens no link.
 */
final readonly class SigningToken
{
    private function __construct(
        public string $value,
    ) {
    }

    public static function generate(): self
    {
        return new self(sodium_bin2base64(random_bytes(32), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING));
    }

    /**
     * The token a link carries, or `null` when it cannot be one.
     */
    public static function read(string $value): ?self
    {
        return 1 === preg_match('/\A[A-Za-z0-9_-]{43}\z/', $value) ? new self($value) : null;
    }

    public function hash(): string
    {
        return hash('sha256', $this->value);
    }
}
