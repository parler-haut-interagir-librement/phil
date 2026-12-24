<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Infrastructure\Memory;

use Override;
use Phil\PressKitBundle\Domain\Contract\PressKitStore;
use Phil\PressKitBundle\Domain\PressKit;

/**
 * The press kits in memory, for tests and for an application that builds its kits in code.
 */
final class InMemoryPressKitStore implements PressKitStore
{
    /** @var array<string, PressKit> */
    private array $kits = [];

    public function __construct(PressKit ...$kits)
    {
        foreach ($kits as $kit) {
            $this->save($kit);
        }
    }

    #[Override]
    public function find(string $key): ?PressKit
    {
        return $this->kits[$key] ?? null;
    }

    #[Override]
    public function all(): array
    {
        $kits = $this->kits;
        ksort($kits, \SORT_STRING);

        return array_values($kits);
    }

    #[Override]
    public function save(PressKit $kit): void
    {
        $this->kits[$kit->key] = $kit;
    }

    #[Override]
    public function remove(string $key): void
    {
        unset($this->kits[$key]);
    }
}
