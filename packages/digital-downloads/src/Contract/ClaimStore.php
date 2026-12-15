<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads\Contract;

use DateTimeImmutable;
use Phil\DigitalDownloads\Claim;

/**
 * Where the requests for free products wait for their confirmation: one by address and product.
 */
interface ClaimStore
{
    /**
     * Keeps the request, in place of the one the same address made for the same product.
     */
    public function save(Claim $claim): void;

    /**
     * The request the address made for the product, if one waits.
     */
    public function pending(string $email, string $product): ?Claim;

    /**
     * The request whose secret has this hash, if one waits.
     */
    public function find(string $hash): ?Claim;

    /**
     * Removes the request whose secret has this hash and returns it, in one atomic step: of two confirmations of the
     * same link, only one gets it.
     */
    public function take(string $hash): ?Claim;

    /**
     * Removes the requests made before the date, never confirmed.
     *
     * @return int how many were removed
     */
    public function purge(DateTimeImmutable $before): int;
}
