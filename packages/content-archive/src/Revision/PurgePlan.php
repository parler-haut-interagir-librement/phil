<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Revision;

use Phil\ContentTransfer\ItemRef;

/**
 * The preview of a purge: which points an editor can still go back to, and which go.
 */
final readonly class PurgePlan
{
    /**
     * @param list<PurgeDecision> $decisions the oldest revision first
     * @param string              $signature of the history it was made from
     */
    public function __construct(
        public ItemRef $ref,
        public int $drafts,
        public array $decisions,
        public string $signature,
    ) {
    }

    /**
     * @return list<PurgeDecision>
     */
    public function kept(): array
    {
        return array_values(array_filter($this->decisions, static fn (PurgeDecision $decision): bool => $decision->reason->keeps()));
    }

    /**
     * @return list<PurgeDecision>
     */
    public function removed(): array
    {
        return array_values(array_filter($this->decisions, static fn (PurgeDecision $decision): bool => !$decision->reason->keeps()));
    }
}
