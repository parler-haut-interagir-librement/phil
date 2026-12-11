<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Domain\Roles;

/**
 * Server roles to give and to take from one member.
 */
final readonly class RoleChanges
{
    /**
     * @param list<string> $added
     * @param list<string> $removed
     */
    public function __construct(
        public array $added,
        public array $removed,
    ) {
    }

    public function isEmpty(): bool
    {
        return [] === $this->added && [] === $this->removed;
    }

    /**
     * The changes that undo these ones.
     */
    public function reversed(): self
    {
        return new self($this->removed, $this->added);
    }
}
