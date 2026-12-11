<?php

declare(strict_types=1);

namespace Phil\Assessment\Exception;

use RuntimeException;

/**
 * An operation an attempt refuses in its state: an answer after its end or its deadline, a try beyond those allowed,
 * an item it does not hold. The reason is one of the constants, which a screen translates.
 */
final class AttemptRefused extends RuntimeException implements AssessmentException
{
    public const string ENDED = 'attempt.ended';

    public const string EXPIRED = 'attempt.expired';

    public const string NO_TRIES_LEFT = 'attempt.no_tries_left';

    public const string UNKNOWN_ITEM = 'attempt.unknown_item';

    public const string CERTAINTY_REQUIRED = 'attempt.certainty_required';

    public const string CERTAINTY_NOT_USED = 'attempt.certainty_not_used';

    public const string NOT_MANUAL = 'attempt.not_manual';

    public const string MARK_OUT_OF_RANGE = 'attempt.mark_out_of_range';

    public const string NOT_ENDED = 'attempt.not_ended';

    public const string NO_ATTEMPTS_LEFT = 'attempt.no_attempts_left';

    public function __construct(
        public readonly string $reason,
    ) {
        parent::__construct(\sprintf('The attempt refuses the operation: %s.', $reason));
    }

    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
