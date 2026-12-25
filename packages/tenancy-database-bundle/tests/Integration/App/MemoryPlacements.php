<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Tests\Integration\App;

use Closure;
use Override;
use Phil\TenancyBundle\Domain\Placement\Placement;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyDatabaseBundle\Application\Contract\PlacedTenants;
use Phil\TenancyDatabaseBundle\Application\Contract\PlacementStore;
use RuntimeException;

/**
 * Placements kept in memory, from the database of each dedicated tenant: what an application keeps in a table of its
 * shared database. A store that fails on its next `place()` stands in for a store that is down.
 */
final class MemoryPlacements implements PlacementStore, PlacedTenants
{
    /** @var array<string, Placement> */
    private array $placements = [];

    private bool $failNext = false;

    private int $reads = 0;

    /** @var array<int, Closure(): void> */
    private array $onRead = [];

    /** @var ?Closure(): void */
    private ?Closure $onPlace = null;

    /**
     * @param array<string, string> $dedicated
     */
    public function __construct(array $dedicated = [])
    {
        foreach ($dedicated as $tenant => $database) {
            $this->placements[$tenant] = Placement::dedicated($database);
        }
    }

    public function failOnNextPlace(): void
    {
        $this->failNext = true;
    }

    /**
     * Runs work once, as the next placement is about to be recorded.
     *
     * @param Closure(): void $work
     */
    public function onNextPlace(Closure $work): void
    {
        $this->onPlace = $work;
    }

    /**
     * Runs work once, before the nth placement read from now.
     *
     * @param Closure(): void $work
     */
    public function onRead(int $read, Closure $work): void
    {
        $this->reads = 0;
        $this->onRead = [$read => $work];
    }

    #[Override]
    public function placementOf(TenantId $tenant): Placement
    {
        $work = $this->onRead[++$this->reads] ?? null;

        if ($work instanceof Closure) {
            $this->onRead = [];
            $work();
        }

        return $this->placements[$tenant->value] ?? Placement::shared();
    }

    #[Override]
    public function place(TenantId $tenant, Placement $placement): void
    {
        if ($this->failNext) {
            $this->failNext = false;

            throw new RuntimeException('The placement store is down.');
        }

        $work = $this->onPlace;
        $this->onPlace = null;
        $work?->__invoke();

        $this->placements[$tenant->value] = $placement;
    }

    #[Override]
    public function placedTenants(): iterable
    {
        foreach (array_keys($this->placements) as $tenant) {
            yield TenantId::fromString($tenant);
        }
    }
}
