<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Tests\Unit\Fixture;

use Override;
use Phil\GlossaryBundle\Application\Contract\TermSourceInterface;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryScope;

/**
 * Entries given by scope key, counting the reads and the invalidations.
 */
final class CountingSource implements TermSourceInterface
{
    public int $reads = 0;

    /** @var list<string> */
    public array $invalidated = [];

    /**
     * @param array<string, list<GlossaryEntry>> $entries by scope key
     */
    public function __construct(
        public array $entries = [],
    ) {
    }

    #[Override]
    public function entries(GlossaryScope $scope): array
    {
        ++$this->reads;

        return $this->entries[$scope->key()] ?? [];
    }

    #[Override]
    public function invalidate(GlossaryScope $scope): void
    {
        $this->invalidated[] = $scope->key();
    }
}
