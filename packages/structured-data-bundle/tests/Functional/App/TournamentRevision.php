<?php

declare(strict_types=1);

namespace Phil\StructuredDataBundle\Tests\Functional\App;

use Phil\StructuredData\Contract\Approvable;

final readonly class TournamentRevision implements Approvable
{
    public function __construct(
        public string $startDate,
        public string $venue,
        private bool $approved,
    ) {
    }

    public function isApproved(): bool
    {
        return $this->approved;
    }
}
