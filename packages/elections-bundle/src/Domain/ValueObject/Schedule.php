<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Domain\ValueObject;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Phil\ElectionsBundle\Domain\Enum\ElectionPhase;
use Phil\ElectionsBundle\Domain\Exception\InvalidElection;
use Phil\ElectionsBundle\Domain\Identifier;

/**
 * When the phases of an election begin, in UTC: the nominations open, then close; the questionnaire runs from their
 * closing to the opening of the ballot, and lasts no time when both are the same instant; the ballot closes last.
 *
 * A schedule may hold a primary, from its opening to the opening of the ballot: when more candidates stand than its
 * finalists, the members approve those they want on the ballot, and the finalists approved most go on it — all those
 * tied for the last place, so that no lot decides who stands. The questionnaire then ends when the primary opens.
 */
final readonly class Schedule
{
    /** The longest an election runs, from the opening of its nominations to the closing of its ballot. */
    public const string LONGEST = 'P1Y';

    private function __construct(
        public DateTimeImmutable $nominationsOpenAt,
        public DateTimeImmutable $nominationsCloseAt,
        public DateTimeImmutable $votingOpensAt,
        public DateTimeImmutable $votingClosesAt,
        public ?DateTimeImmutable $primaryOpensAt,
        public ?int $finalists,
    ) {
    }

    /**
     * @param ?int $finalists the candidates the primary keeps, more than the seats; given with `$primaryOpensAt` only
     *
     * @throws InvalidElection when the instants are out of order, the election runs more than a year, or the primary
     *                         lacks its opening or its finalists
     */
    public static function of(
        DateTimeImmutable $nominationsOpenAt,
        DateTimeImmutable $nominationsCloseAt,
        DateTimeImmutable $votingOpensAt,
        DateTimeImmutable $votingClosesAt,
        ?DateTimeImmutable $primaryOpensAt = null,
        ?int $finalists = null,
    ): self {
        $utc = new DateTimeZone('UTC');
        [$nominationsOpenAt, $nominationsCloseAt, $votingOpensAt, $votingClosesAt] = array_map(
            static fn (DateTimeImmutable $instant): DateTimeImmutable => $instant->setTimezone($utc),
            [$nominationsOpenAt, $nominationsCloseAt, $votingOpensAt, $votingClosesAt],
        );

        if ($nominationsCloseAt <= $nominationsOpenAt || $votingOpensAt < $nominationsCloseAt || $votingClosesAt <= $votingOpensAt) {
            throw InvalidElection::because('The nominations open, then close no later than the ballot opens, which closes last.');
        }

        if ($votingClosesAt > $nominationsOpenAt->add(new DateInterval(self::LONGEST))) {
            throw InvalidElection::because('An election runs a year at most, from the opening of its nominations to the closing of its ballot.');
        }

        if ((!$primaryOpensAt instanceof DateTimeImmutable) !== (null === $finalists)) {
            throw InvalidElection::because('A primary is given both the instant it opens and the finalists it keeps.');
        }

        $primaryOpensAt = $primaryOpensAt?->setTimezone($utc);

        if ($primaryOpensAt instanceof DateTimeImmutable && ($primaryOpensAt < $nominationsCloseAt || $primaryOpensAt >= $votingOpensAt)) {
            throw InvalidElection::because('A primary opens once the nominations close, and before the ballot opens.');
        }

        if (null !== $finalists && ($finalists < 2 || $finalists > Identifier::MAX_CANDIDACIES)) {
            throw InvalidElection::because(\sprintf('A primary keeps 2 to %d finalists, not %d.', Identifier::MAX_CANDIDACIES, $finalists));
        }

        return new self($nominationsOpenAt, $nominationsCloseAt, $votingOpensAt, $votingClosesAt, $primaryOpensAt, $finalists);
    }

    public function hasPrimary(): bool
    {
        return $this->primaryOpensAt instanceof DateTimeImmutable;
    }

    /**
     * When the phase that follows this one begins, `null` when no date of the schedule ends it. The questionnaire ends
     * when the primary opens, unless the primary was skipped.
     */
    public function endOf(ElectionPhase $phase, bool $primarySkipped = false): ?DateTimeImmutable
    {
        return match ($phase) {
            ElectionPhase::Scheduled => $this->nominationsOpenAt,
            ElectionPhase::Nominations => $this->nominationsCloseAt,
            ElectionPhase::Questionnaire => $primarySkipped ? $this->votingOpensAt : $this->primaryOpensAt ?? $this->votingOpensAt,
            ElectionPhase::Primary => $this->votingOpensAt,
            ElectionPhase::Voting => $this->votingClosesAt,
            default => null,
        };
    }
}
