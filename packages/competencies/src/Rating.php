<?php

declare(strict_types=1);

namespace Phil\Competencies;

use DateTimeImmutable;
use Phil\Competencies\Exception\InvalidRating;

/**
 * A level a person reached on a competency at an instant, and what it rests on: the kind of evidence, the identifier of
 * its source — an attempt, a course, a claim — and the identifier of the person who rated, required for prior
 * learning. Identifiers only: a rating holds no name, no address, no answer.
 */
final readonly class Rating
{
    public function __construct(
        public string $competencyId,
        public string $level,
        public DateTimeImmutable $ratedAt,
        public EvidenceKind $evidence = EvidenceKind::Manual,
        public ?string $sourceId = null,
        public ?string $raterId = null,
    ) {
        foreach (['competency' => $competencyId, 'level' => $level, 'source' => $sourceId, 'rater' => $raterId] as $what => $identifier) {
            $problem = null === $identifier ? null : Text::identifierProblem($identifier);

            if (null !== $problem) {
                throw InvalidRating::because(\sprintf('the identifier of its %s %s', $what, $problem));
            }
        }

        if (EvidenceKind::PriorLearning === $evidence && null === $raterId) {
            throw InvalidRating::because('a rating of prior learning names the reviewer who accepted it');
        }
    }
}
