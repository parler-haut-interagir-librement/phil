<?php

declare(strict_types=1);

namespace Phil\ModerationBundle\Application\Event;

use Phil\ModerationBundle\Domain\ValueObject\Appeal;

/**
 * A member appealed a decision that restricted them.
 */
final readonly class AppealFiled
{
    public function __construct(
        public Appeal $appeal,
    ) {
    }
}
