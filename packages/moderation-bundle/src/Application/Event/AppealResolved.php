<?php

declare(strict_types=1);

namespace Phil\ModerationBundle\Application\Event;

use Phil\ModerationBundle\Domain\ValueObject\Appeal;

/**
 * A role other than the one that decided resolved an appeal; the member reads the answer.
 */
final readonly class AppealResolved
{
    public function __construct(
        public Appeal $appeal,
    ) {
    }
}
