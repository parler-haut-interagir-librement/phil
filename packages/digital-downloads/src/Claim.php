<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads;

use DateTimeImmutable;

/**
 * A request for a free product, waiting for its address to be confirmed: only the SHA-256 of the secret sent to the
 * address is kept.
 */
final readonly class Claim
{
    /**
     * @param string $email the address that asked, normalized
     * @param string $hash  the SHA-256 of the secret of the confirmation link, in hexadecimal
     */
    public function __construct(
        public string $email,
        public string $product,
        public string $hash,
        public DateTimeImmutable $requestedAt,
    ) {
    }
}
