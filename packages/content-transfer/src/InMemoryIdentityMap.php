<?php

declare(strict_types=1);

namespace Phil\ContentTransfer;

use Override;
use Phil\ContentTransfer\Contract\IdentityMapInterface;

/**
 * The identity map in memory, for tests and for a transfer that need not be repeated.
 */
final class InMemoryIdentityMap implements IdentityMapInterface
{
    /**
     * @var array<string, array<string, string>> by source site, then by item key
     */
    private array $targets = [];

    #[Override]
    public function targetOf(string $origin, ItemRef $ref): ?string
    {
        return $this->targets[$origin][$ref->key()] ?? null;
    }

    #[Override]
    public function remember(string $origin, ItemRef $ref, string $targetId): void
    {
        $this->targets[Identifier::site($origin)][$ref->key()] = Identifier::id($targetId);
    }

    #[Override]
    public function forget(string $origin, ItemRef $ref): void
    {
        unset($this->targets[$origin][$ref->key()]);
    }
}
