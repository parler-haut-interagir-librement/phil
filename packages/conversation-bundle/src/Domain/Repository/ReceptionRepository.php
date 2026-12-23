<?php

declare(strict_types=1);

namespace Phil\ConversationBundle\Domain\Repository;

use Phil\ConversationBundle\Domain\Model\ReceptionSettings;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;

/**
 * Where the reception settings are kept: a participant without any has the default, everyone may write.
 */
interface ReceptionRepository
{
    public function of(ParticipantId $participant): ReceptionSettings;

    public function save(ReceptionSettings $settings): void;

    /**
     * Erases the participant's settings.
     *
     * @return int how many rows were removed
     */
    public function forget(ParticipantId $participant): int;
}
