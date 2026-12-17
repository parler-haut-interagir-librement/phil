<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads\Doctrine;

/**
 * What `KeyMigration::plan()` found: the rights to move, the keys two mailboxes share, and the orders whose address the
 * shop does not give.
 */
final readonly class KeyPlan
{
    /**
     * @param list<array{string, string, string}> $moves   each right to move: its identifier, its key and its address
     * @param array<string, list<string>>         $shared  the addresses that share a key, by key, none of them moved
     * @param list<string>                        $unknown the orders whose rights stay where they are, the shop giving
     *                                                     no address for them, or one of another key
     */
    public function __construct(
        public array $moves,
        public array $shared,
        public array $unknown,
    ) {
    }

    /**
     * Whether a key is refused, two mailboxes sharing it: who owns which right is then for a person to decide.
     */
    public function isRefused(): bool
    {
        return [] !== $this->shared;
    }
}
