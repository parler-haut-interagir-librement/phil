<?php

declare(strict_types=1);

namespace Phil\ContentTransfer;

/**
 * What an import did: the steps of its plan, each item that arrived with its identifier on the target site, and the
 * addresses of the source site left as written in the items it wrote, those the target site gave no address for
 * included.
 */
final readonly class TransferReport
{
    /**
     * @param list<Step>          $steps
     * @param list<RemainingLink> $remainingLinks
     */
    public function __construct(
        public array $steps,
        public array $remainingLinks,
    ) {
    }

    /**
     * The identifier on the target site of an item that arrived, or null.
     */
    public function targetOf(ItemRef $ref): ?string
    {
        foreach ($this->steps as $step) {
            if ($step->ref->equals($ref)) {
                return $step->targetId;
            }
        }

        return null;
    }

    public function count(Action $action): int
    {
        return \count(array_filter($this->steps, static fn (Step $step): bool => $step->action === $action));
    }
}
