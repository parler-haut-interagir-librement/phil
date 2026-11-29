<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Application\Exception;

use Phil\MentoringBundle\Domain\Status\RefusalReason;
use RuntimeException;

/**
 * A request the rules of mentoring refuse; its reason says why, for the application to word.
 */
final class MentoringRefused extends RuntimeException
{
    public function __construct(
        public readonly RefusalReason $reason,
    ) {
        parent::__construct($reason->message());
    }
}
