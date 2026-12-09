<?php

declare(strict_types=1);

namespace Phil\ContentTransfer;

/**
 * One line of a plan or of a report: an item, what is done with it, and its identifier on the target site when it
 * has one — known before the import except for an item to create, given in the report once it is created.
 */
final readonly class Step
{
    public function __construct(
        public ItemRef $ref,
        public Action $action,
        public ?string $targetId = null,
    ) {
    }

    public function withTarget(string $targetId): self
    {
        return new self($this->ref, $this->action, $targetId);
    }
}
