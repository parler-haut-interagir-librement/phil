<?php

declare(strict_types=1);

namespace Phil\LiveChat\Tests\Unit\Fixture;

use DateTimeImmutable;
use Override;
use Phil\LiveChat\Contract\AvailabilityInterface;

/**
 * Available or not as the test sets it, keeping the moments it was asked about.
 */
final class SwitchedAvailability implements AvailabilityInterface
{
    /** @var list<DateTimeImmutable> */
    public array $asked = [];

    public function __construct(
        public bool $available = true,
    ) {
    }

    #[Override]
    public function isAvailableAt(DateTimeImmutable $moment): bool
    {
        $this->asked[] = $moment;

        return $this->available;
    }
}
