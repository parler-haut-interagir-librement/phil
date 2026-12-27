<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Watch;

use DateTimeImmutable;
use Phil\DigitalSignage\Screen\Screen;

/**
 * When a screen last asked for its page, and what that says of it at the instant of the check.
 */
final readonly class ScreenContact
{
    public function __construct(
        public Screen $screen,
        public ContactState $state,
        public ?DateTimeImmutable $lastAt,
    ) {
    }
}
