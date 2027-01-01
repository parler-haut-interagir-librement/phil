<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Infrastructure\Money;

use Override;
use Phil\DirectoryBundle\Application\Contract\GenrePrices;
use Phil\DirectoryBundle\Domain\Exception\ListingRefused;

/**
 * `GenrePrices` on phil/money.
 */
final readonly class LibraryGenrePrices implements GenrePrices
{
    public const int MAX = 50;

    #[Override]
    public function stored(array $prices): array
    {
        return array_map(static fn (PriceLine $line): array => $line->toArray(), $this->read($prices));
    }

    /**
     * @return list<PriceLine>
     */
    #[Override]
    public function read(array $prices): array
    {
        if (\count($prices) > self::MAX) {
            throw ListingRefused::because(\sprintf('A listing has %d prices at most.', self::MAX));
        }

        return array_values(array_map(PriceLine::from(...), $prices));
    }
}
