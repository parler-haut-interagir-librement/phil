<?php

declare(strict_types=1);

namespace Phil\ShareLinks\Tests\Unit;

use Closure;
use Override;
use Phil\ShareLinks\Contract\VisitStore;
use Phil\ShareLinks\VisitCount;

/**
 * Counts one visit, once what another process does meanwhile is done.
 */
final readonly class InterruptedVisits implements VisitStore
{
    /**
     * @param Closure(): mixed $meanwhile
     */
    public function __construct(private Closure $meanwhile)
    {
    }

    #[Override]
    public function record(string $linkId, string $day, string $fingerprint): void
    {
    }

    #[Override]
    public function count(string $linkId): VisitCount
    {
        ($this->meanwhile)();

        return new VisitCount(1, 1);
    }
}
