<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Infrastructure\Memory;

use DateTimeZone;
use Override;
use Phil\TimezoneDisplayBundle\Application\Contract\AccountTimeZoneStoreInterface;

/**
 * The accounts' zones in memory, for tests: forgotten at the end of the process.
 */
final class InMemoryAccountTimeZoneStore implements AccountTimeZoneStoreInterface
{
    /** @var array<string, ?DateTimeZone> */
    private array $zones = [];

    /** @var array<string, bool> */
    private array $declined = [];

    #[Override]
    public function zoneOf(string $account): ?DateTimeZone
    {
        return $this->zones[$account] ?? null;
    }

    #[Override]
    public function hasDeclined(string $account): bool
    {
        return $this->declined[$account] ?? false;
    }

    #[Override]
    public function save(string $account, DateTimeZone $zone): void
    {
        $this->zones[$account] = $zone;
        unset($this->declined[$account]);
    }

    #[Override]
    public function decline(string $account): void
    {
        $this->declined[$account] = true;
    }

    #[Override]
    public function forget(string $account): void
    {
        unset($this->zones[$account], $this->declined[$account]);
    }
}
