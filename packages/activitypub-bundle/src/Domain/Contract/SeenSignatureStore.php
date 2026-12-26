<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain\Contract;

use DateTimeImmutable;

/**
 * The signatures already received, kept for as long as their date would still be accepted.
 */
interface SeenSignatureStore
{
    /**
     * Records a signature and forgets those whose time has passed. Two processes that receive the same one together must
     * not both be answered true.
     *
     * @param string $signature a SHA-256, in hexadecimal
     *
     * @return bool false when the signature was seen already
     */
    public function remember(string $signature, DateTimeImmutable $until, DateTimeImmutable $now): bool;
}
