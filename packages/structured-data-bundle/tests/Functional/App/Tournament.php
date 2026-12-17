<?php

declare(strict_types=1);

namespace Phil\StructuredDataBundle\Tests\Functional\App;

use Phil\StructuredData\Contract\Revisioned;

/**
 * A tournament whose page shows its approved revision while an editor works on a draft of the next one.
 */
final readonly class Tournament implements Revisioned
{
    public function __construct(
        public ?TournamentRevision $approved,
        public TournamentRevision $draft,
    ) {
    }

    public function approvedRevision(): ?TournamentRevision
    {
        return $this->approved;
    }
}
