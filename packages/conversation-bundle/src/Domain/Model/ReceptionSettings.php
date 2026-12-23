<?php

declare(strict_types=1);

namespace Phil\ConversationBundle\Domain\Model;

use Phil\ConversationBundle\Domain\Reception\WhoCanWrite;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;

/**
 * What a participant receives: who may start a conversation with them.
 */
final class ReceptionSettings
{
    public function __construct(
        public readonly ParticipantId $participant,
        private WhoCanWrite $whoCanWrite = WhoCanWrite::Everyone,
    ) {
    }

    public function whoCanWrite(): WhoCanWrite
    {
        return $this->whoCanWrite;
    }

    public function allow(WhoCanWrite $whoCanWrite): void
    {
        $this->whoCanWrite = $whoCanWrite;
    }
}
