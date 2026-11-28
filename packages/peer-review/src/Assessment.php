<?php

declare(strict_types=1);

namespace Phil\PeerReview;

use DateTimeImmutable;
use DateTimeInterface;
use Phil\PeerReview\Exception\InvalidInput;
use Phil\PeerReview\Internal\Identifier;
use Phil\PeerReview\Internal\Utc;
use Phil\ProposalReview\Score;

/**
 * An assessment of a submission: the rubric filled by one reviewer, and their comment. A reviewer assesses a
 * submission once; assessing it again during the phase replaces the earlier assessment.
 */
final readonly class Assessment
{
    public const int MAX_COMMENT_LENGTH = 20_000;

    public string $activity;

    public string $submission;

    public string $reviewer;

    public DateTimeImmutable $submittedAt;

    /**
     * @param list<Score> $scores  checked against the rubric of the activity when the assessment is submitted
     * @param string      $comment UTF-8 text, at most MAX_COMMENT_LENGTH bytes
     *
     * @throws InvalidInput
     */
    public function __construct(
        string $activity,
        string $submission,
        string $reviewer,
        public AssessmentKind $kind,
        public array $scores,
        public string $comment,
        DateTimeInterface $submittedAt,
    ) {
        $this->activity = Identifier::check($activity, 'activity');
        $this->submission = Identifier::check($submission, 'submission');
        $this->reviewer = Identifier::check($reviewer, 'reviewer');

        if (\strlen($comment) > self::MAX_COMMENT_LENGTH || 1 !== preg_match('//u', $comment)) {
            throw InvalidInput::because(\sprintf('A comment is UTF-8 text of at most %d bytes.', self::MAX_COMMENT_LENGTH));
        }
        $this->submittedAt = Utc::of($submittedAt);
    }
}
