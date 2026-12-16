<?php

declare(strict_types=1);

namespace Phil\AgeGateBundle\Tests\Unit\Fixture;

use Override;
use Phil\AgeGateBundle\Application\Contract\AgeRestrictedInterface;

/**
 * A game table of the application, open from its minimum age.
 */
final readonly class Table implements AgeRestrictedInterface
{
    public function __construct(
        private int $minimumAge,
    ) {
    }

    #[Override]
    public function minimumAge(): int
    {
        return $this->minimumAge;
    }
}
