<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Application\Contract;

use DateTimeImmutable;
use Phil\IdeasBundle\Domain\Enum\ConsultationBallot;
use Phil\IdeasBundle\Domain\ValueObject\ConsultationResult;

/**
 * The polls a consultation is put to. The bundle ships an adapter for phil/poll-bundle; an application with another
 * voting system implements it and names the service in `phil_ideas.consultations.service`.
 */
interface ConsultationPollsInterface
{
    /**
     * Opens a poll whose options are the ideas, in the name of the member who opens the consultation, and returns its
     * identifier, 1 to 64 bytes.
     *
     * @param array<string, string> $ideas the title of each of the 2 to 20 ideas, by identifier, in the order to show
     */
    public function open(string $consultationId, string $openedBy, string $question, array $ideas, ConsultationBallot $ballot, ?DateTimeImmutable $closesAt): string;

    /**
     * Closes the poll, in the name of the member who opened the consultation, and returns its count. Closing a poll
     * already closed changes nothing and returns its count again.
     */
    public function close(string $pollId, string $openedBy): ConsultationResult;
}
