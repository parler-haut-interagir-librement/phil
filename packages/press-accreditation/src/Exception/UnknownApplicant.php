<?php

declare(strict_types=1);

namespace Phil\PressAccreditation\Exception;

use OutOfBoundsException;

/**
 * A decision that names an applicant without a request at the desk.
 */
final class UnknownApplicant extends OutOfBoundsException implements PressAccreditationException
{
    public function __construct(
        public readonly string $applicant,
    ) {
        parent::__construct(\sprintf('The press desk has no request from "%s".', $applicant));
    }
}
