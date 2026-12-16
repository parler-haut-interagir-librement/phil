<?php

declare(strict_types=1);

namespace Phil\ShareLinks;

use Override;
use Phil\ShareLinks\Contract\VisitStore;

/**
 * A visit store for tests and for a script that runs once and exits.
 */
final class InMemoryVisitStore implements VisitStore
{
    /** @var array<string, array<string, list<string>>> by link id and day, the fingerprint of each opening */
    private array $visitors = [];

    #[Override]
    public function record(string $linkId, string $day, string $fingerprint): void
    {
        $this->visitors[$linkId][$day][] = $fingerprint;
    }

    #[Override]
    public function count(string $linkId): VisitCount
    {
        $total = 0;
        $unique = 0;
        foreach ($this->visitors[$linkId] ?? [] as $fingerprints) {
            $total += \count($fingerprints);
            $unique += \count(array_unique($fingerprints));
        }

        return new VisitCount($total, $unique);
    }
}
