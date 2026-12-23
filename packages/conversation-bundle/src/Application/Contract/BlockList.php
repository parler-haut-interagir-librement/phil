<?php

declare(strict_types=1);

namespace Phil\ConversationBundle\Application\Contract;

use Phil\ConversationBundle\Domain\Exception\InvalidParticipant;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;

/**
 * The people a participant blocks, which the pages show and change; kept by the application, never by the bundle.
 */
interface BlockList
{
    /**
     * @throws InvalidParticipant when blocking oneself, or one more person past the limit of the list
     */
    public function block(ParticipantId $participant, ParticipantId $other): void;

    public function unblock(ParticipantId $participant, ParticipantId $other): void;

    /**
     * @return list<ParticipantId>
     */
    public function blockedBy(ParticipantId $participant): array;
}
