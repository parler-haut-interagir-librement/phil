<?php

declare(strict_types=1);

namespace Phil\ContentTransfer;

/**
 * The preview of an import, before anything is written: one step per item the roots lead to, the roots first, then in
 * the order the references are followed; and the addresses of the source site that will still point there. Items of
 * the package the roots do not lead to, through the rules, are not in it.
 *
 * `Importer::apply()` carries it out as it is: build it again if the target site may have changed since.
 */
final readonly class TransferPlan
{
    /**
     * @param list<Step>          $steps
     * @param list<RemainingLink> $remainingLinks
     */
    public function __construct(
        public TransferPackage $package,
        public array $steps,
        public array $remainingLinks,
    ) {
    }

    public function step(ItemRef $ref): ?Step
    {
        foreach ($this->steps as $step) {
            if ($step->ref->equals($ref)) {
                return $step;
            }
        }

        return null;
    }

    /**
     * How many items the import treats so, for a summary: "12 created, 3 updated, 2 missing".
     */
    public function count(Action $action): int
    {
        return \count(array_filter($this->steps, static fn (Step $step): bool => $step->action === $action));
    }
}
