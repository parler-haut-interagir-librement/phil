<?php

declare(strict_types=1);

namespace Phil\PeerReview;

use Phil\PeerReview\Exception\InvalidInput;
use Phil\PeerReview\Internal\Identifier;

/**
 * A submission given to a reviewer to assess.
 */
final readonly class Allocation
{
    public string $activity;

    public string $submission;

    public string $reviewer;

    /**
     * @throws InvalidInput
     */
    public function __construct(string $activity, string $submission, string $reviewer)
    {
        $this->activity = Identifier::check($activity, 'activity');
        $this->submission = Identifier::check($submission, 'submission');
        $this->reviewer = Identifier::check($reviewer, 'reviewer');
    }
}
