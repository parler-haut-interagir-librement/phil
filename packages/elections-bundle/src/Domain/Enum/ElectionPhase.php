<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Domain\Enum;

/**
 * Where an election stands. A draft is prepared by its managers; once announced, it follows its schedule: candidacies
 * are submitted, then answer the questionnaire, then a primary keeps the finalists when the schedule holds one and
 * more candidates stand, then the ballot is open, then the scrutineers check the count before they publish it. An
 * election may be cancelled at any time before its result is published.
 */
enum ElectionPhase: string
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Nominations = 'nominations';
    case Questionnaire = 'questionnaire';
    case Primary = 'primary';
    case Voting = 'voting';
    case Counting = 'counting';
    case Published = 'published';
    case Cancelled = 'cancelled';

    /**
     * Whether the election, its seats, its questions and its schedule may still be changed.
     */
    public function isEditable(): bool
    {
        return self::Draft === $this || self::Scheduled === $this;
    }

    /**
     * Whether a candidacy may still be revised, answer the questionnaire, be withdrawn or be disqualified: once the
     * primary or the ballot is open, the candidates on it stay as they are.
     */
    public function keepsCandidaciesOpen(): bool
    {
        return self::Nominations === $this || self::Questionnaire === $this;
    }

    /**
     * Whether the election is over, published or cancelled.
     */
    public function isOver(): bool
    {
        return self::Published === $this || self::Cancelled === $this;
    }
}
