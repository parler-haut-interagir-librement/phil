<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Tests\Unit\Fixture;

use DateTimeZone;
use Override;
use Phil\TimezoneDisplayBundle\Application\Contract\AccountTimeZoneStoreInterface;
use Phil\TimezoneDisplayBundle\Infrastructure\Memory\InMemoryAccountTimeZoneStore;

/**
 * The store in memory, counting its reads, so that a test sees an account read once per request.
 */
final class CountingStore implements AccountTimeZoneStoreInterface
{
    public int $reads = 0;

    public function __construct(
        public readonly InMemoryAccountTimeZoneStore $inner = new InMemoryAccountTimeZoneStore(),
    ) {
    }

    #[Override]
    public function zoneOf(string $account): ?DateTimeZone
    {
        ++$this->reads;

        return $this->inner->zoneOf($account);
    }

    #[Override]
    public function hasDeclined(string $account): bool
    {
        ++$this->reads;

        return $this->inner->hasDeclined($account);
    }

    #[Override]
    public function save(string $account, DateTimeZone $zone): void
    {
        $this->inner->save($account, $zone);
    }

    #[Override]
    public function decline(string $account): void
    {
        $this->inner->decline($account);
    }

    #[Override]
    public function forget(string $account): void
    {
        $this->inner->forget($account);
    }
}
