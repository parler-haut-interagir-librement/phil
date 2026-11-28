<?php

declare(strict_types=1);

namespace Phil\Competencies;

use DateTimeImmutable;
use Phil\Competencies\Exception\InvalidRating;

/**
 * A person's claim to master a competency already, with the identifiers of the documents that show it — at most 20 —,
 * waiting for a reviewer. Accepted, it becomes a rating of prior learning at the level the reviewer grants; a person
 * never reviews their own claim.
 */
final readonly class PriorLearningClaim
{
    public const int MAX_EVIDENCE = 20;

    /** @var list<string> */
    public array $evidenceIds;

    /**
     * @param list<string> $evidenceIds the identifiers of the documents, as the application stores them
     */
    public function __construct(
        public string $id,
        public string $learnerId,
        public string $competencyId,
        public string $claimedLevel,
        public DateTimeImmutable $submittedAt,
        array $evidenceIds = [],
    ) {
        foreach (['claim' => $id, 'learner' => $learnerId, 'competency' => $competencyId, 'claimed level' => $claimedLevel] as $what => $identifier) {
            $problem = Text::identifierProblem($identifier);

            if (null !== $problem) {
                throw InvalidRating::because(\sprintf('the identifier of the %s %s', $what, $problem));
            }
        }

        if (\count($evidenceIds) > self::MAX_EVIDENCE) {
            throw InvalidRating::because(\sprintf('a claim of prior learning holds at most %d documents', self::MAX_EVIDENCE));
        }

        foreach ($evidenceIds as $evidenceId) {
            $problem = Text::identifierProblem($evidenceId);

            if (null !== $problem) {
                throw InvalidRating::because(\sprintf('the identifier of a document %s', $problem));
            }
        }

        $this->evidenceIds = array_values(array_unique($evidenceIds));
    }

    /**
     * The rating the claim becomes once a reviewer accepts it, at the claimed level or at the one the reviewer grants.
     *
     * @throws InvalidRating when the learner reviews their own claim, or the review comes before the claim
     */
    public function accept(string $reviewerId, DateTimeImmutable $reviewedAt, ?string $level = null): Rating
    {
        if ($reviewerId === $this->learnerId) {
            throw InvalidRating::because('a person never reviews their own claim of prior learning');
        }

        if ($reviewedAt < $this->submittedAt) {
            throw InvalidRating::because('a claim of prior learning is reviewed after it was submitted');
        }

        return new Rating($this->competencyId, $level ?? $this->claimedLevel, $reviewedAt, EvidenceKind::PriorLearning, $this->id, $reviewerId);
    }
}
