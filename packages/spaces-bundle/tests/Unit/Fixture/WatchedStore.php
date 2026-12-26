<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Tests\Unit\Fixture;

use Closure;
use Override;
use Phil\Spaces\Contract\SpaceStoreInterface;
use Phil\Spaces\Exception\InvalidSpace;
use Phil\Spaces\InMemorySpaceStore;
use Phil\Spaces\SpaceRef;
use Phil\Spaces\SpaceState;

/**
 * A store that counts what it is asked, and lets someone else act right after a save.
 */
final class WatchedStore implements SpaceStoreInterface
{
    public int $reads = 0;

    public int $saves = 0;

    /** @var (Closure(self): void)|null called once, after the next save */
    public ?Closure $meanwhile = null;

    /** What every save is refused with. */
    public ?InvalidSpace $refusal = null;

    public function __construct(
        private readonly SpaceStoreInterface $store = new InMemorySpaceStore(),
    ) {
    }

    #[Override]
    public function find(SpaceRef $space): ?SpaceState
    {
        ++$this->reads;

        return $this->store->find($space);
    }

    #[Override]
    public function save(SpaceState $state, int $expectedVersion): void
    {
        if ($this->refusal instanceof InvalidSpace) {
            throw $this->refusal;
        }

        ++$this->saves;
        $this->store->save($state, $expectedVersion);
        $meanwhile = $this->meanwhile;
        $this->meanwhile = null;
        $meanwhile?->__invoke($this);
    }

    #[Override]
    public function remove(SpaceRef $space): void
    {
        $this->store->remove($space);
    }
}
