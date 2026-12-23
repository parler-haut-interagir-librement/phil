<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Infrastructure\Memory;

use Override;
use Phil\UserBlocks\Target;
use Phil\UserBlocksBundle\Application\Contract\InstanceBlocksStoreInterface;
use Phil\UserBlocksBundle\Application\InstanceBlock;

/**
 * The measures of the instance and their lifts in memory, for tests and the "memory" store: lost with the process.
 */
final class InMemoryInstanceBlocksStore implements InstanceBlocksStoreInterface
{
    /** @var array<string, InstanceBlock> by target key, in the order first taken */
    private array $blocks = [];

    /** @var array<string, array<string, string>> target keys by member, then by key */
    private array $lifts = [];

    #[Override]
    public function save(InstanceBlock $block): void
    {
        $this->blocks[$block->target->key()] = $block;
    }

    #[Override]
    public function remove(Target $target): void
    {
        unset($this->blocks[$target->key()]);

        foreach ($this->lifts as $member => $keys) {
            unset($keys[$target->key()]);
            $this->lifts[$member] = $keys;
        }

        $this->lifts = array_filter($this->lifts);
    }

    #[Override]
    public function all(): array
    {
        return array_values($this->blocks);
    }

    #[Override]
    public function lift(string $member, Target $target): void
    {
        $this->lifts[$member][$target->key()] = $target->key();
    }

    #[Override]
    public function restore(string $member, Target $target): void
    {
        unset($this->lifts[$member][$target->key()]);
        $this->lifts = array_filter($this->lifts);
    }

    #[Override]
    public function liftedBy(array $members): array
    {
        $lifted = [];

        foreach ($members as $member) {
            if (isset($this->lifts[$member])) {
                $lifted[$member] = array_values($this->lifts[$member]);
            }
        }

        return $lifted;
    }

    #[Override]
    public function forget(string $member): void
    {
        unset($this->lifts[$member]);
    }
}
