<?php

declare(strict_types=1);

namespace Phil\ConversationBundle\Application\Contract;

use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;

/**
 * What the measures the members take against one another — blocks, ignores, mutes — let through between two
 * participants. A refusal is never explained to the author, who would learn that a measure exists.
 */
interface ParticipantInteractions
{
    /**
     * Whether the author may start a conversation with the recipient, or write to them in a direct one.
     */
    public function mayWrite(ParticipantId $author, ParticipantId $recipient): bool;

    /**
     * The recipients to notify of the author's message, in the order given.
     *
     * @param list<ParticipantId> $recipients
     *
     * @return list<ParticipantId>
     */
    public function toNotify(ParticipantId $author, array $recipients, string $body): array;
}
