<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Application\Exception;

use Phil\Assessment\Exception\AssessmentException;
use RuntimeException;

/**
 * An operation the bundle refuses, with one of the constants as reason, which a screen translates.
 */
final class AssessmentRefused extends RuntimeException implements AssessmentException
{
    public const string NO_ATTEMPTS_LEFT = 'assessment.no_attempts_left';

    public const string BUSY = 'assessment.busy';

    public const string UNTRUSTED_REQUEST = 'assessment.untrusted_request';

    public const string PLAN_CHANGED = 'assessment.plan_changed';

    /** A file larger than a file of questions, refused before it is read further. */
    public const string FILE_TOO_LARGE = 'bank.file_too_large';

    /** A file that did not arrive whole, refused before it is read. */
    public const string FILE_INCOMPLETE = 'bank.file_incomplete';

    public function __construct(
        public readonly string $reason,
    ) {
        parent::__construct(\sprintf('The operation is refused: %s.', $reason));
    }
}
