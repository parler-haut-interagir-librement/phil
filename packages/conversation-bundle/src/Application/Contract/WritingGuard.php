<?php

declare(strict_types=1);

namespace Phil\ConversationBundle\Application\Contract;

use Phil\ConversationBundle\Domain\Exception\WritingRefused;
use Phil\ConversationBundle\Domain\ValueObject\ConversationId;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;

/**
 * Has a say before a message is kept in a conversation that exists, whoever calls `Conversations`: the pages, the
 * application or another package. A package built on the bundle closes its conversations by it. Every guard is asked,
 * and the first refusal stands.
 */
interface WritingGuard
{
    /**
     * @throws WritingRefused when the author may not write in the conversation now
     */
    public function check(ConversationId $id, ParticipantId $author): void;
}
