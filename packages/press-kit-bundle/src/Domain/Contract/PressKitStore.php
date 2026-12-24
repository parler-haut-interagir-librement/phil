<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Domain\Contract;

use Phil\PressKitBundle\Domain\PressKit;

/**
 * Where the press kits are kept, by key.
 */
interface PressKitStore
{
    public function find(string $key): ?PressKit;

    /**
     * Every kit, published or not, by key.
     *
     * @return list<PressKit>
     */
    public function all(): array;

    /**
     * Keeps the kit, replacing the one of the same key.
     */
    public function save(PressKit $kit): void;

    public function remove(string $key): void;
}
