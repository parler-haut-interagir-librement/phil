<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Infrastructure;

use Override;
use Phil\Spaces\Contract\SpaceStoreInterface;
use Phil\Spaces\SpaceRef;
use Phil\Spaces\SpaceState;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Remembers the spaces read until the end of the request or of the message, so that a page asking for tabs, settings
 * and ten permissions reads its space once. A change forgets the space, even when it is refused.
 */
final class RequestSpaceStore implements SpaceStoreInterface, ResetInterface
{
    /** A long command that walks through every space keeps no more than this. */
    private const int MAX_SPACES = 100;

    /** @var array<string, SpaceState|null> by space key */
    private array $states = [];

    public function __construct(
        private readonly SpaceStoreInterface $store,
    ) {
    }

    #[Override]
    public function find(SpaceRef $space): ?SpaceState
    {
        $key = $space->key();

        if (\array_key_exists($key, $this->states)) {
            return $this->states[$key];
        }

        if (\count($this->states) >= self::MAX_SPACES) {
            $this->states = [];
        }

        return $this->states[$key] = $this->store->find($space);
    }

    #[Override]
    public function save(SpaceState $state, int $expectedVersion): void
    {
        unset($this->states[$state->space->key()]);
        $this->store->save($state, $expectedVersion);
    }

    #[Override]
    public function remove(SpaceRef $space): void
    {
        unset($this->states[$space->key()]);
        $this->store->remove($space);
    }

    #[Override]
    public function reset(): void
    {
        $this->states = [];
    }
}
