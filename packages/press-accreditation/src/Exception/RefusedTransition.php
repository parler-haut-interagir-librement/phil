<?php

declare(strict_types=1);

namespace Phil\PressAccreditation\Exception;

use DomainException;

/**
 * A decision the state of a request does not allow, such as approving a refused request before it is appealed.
 */
final class RefusedTransition extends DomainException implements PressAccreditationException
{
    public function __construct(
        public readonly string $applicant,
        public readonly string $reason,
    ) {
        parent::__construct(\sprintf('The request of "%s" cannot change: %s.', $applicant, $reason));
    }
}
