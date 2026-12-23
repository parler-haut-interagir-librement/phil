<?php

declare(strict_types=1);

namespace Phil\ConversationBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Override;
use Phil\ConversationBundle\Domain\Model\ReceptionSettings;
use Phil\ConversationBundle\Domain\Reception\WhoCanWrite;
use Phil\ConversationBundle\Domain\Repository\ReceptionRepository;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;

/**
 * The reception settings kept through DBAL: a row for whom a participant lets write to them, when it is not everyone.
 */
final readonly class DbalReceptionRepository implements ReceptionRepository
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function of(ParticipantId $participant): ReceptionSettings
    {
        $who = $this->connection->fetchOne('SELECT who_can_write FROM '.ConversationTables::RECEPTION.' WHERE participant = ?', [$participant->value]);

        return new ReceptionSettings($participant, (\is_string($who) ? WhoCanWrite::tryFrom($who) : null) ?? WhoCanWrite::Everyone);
    }

    #[Override]
    public function save(ReceptionSettings $settings): void
    {
        $participant = $settings->participant->value;

        $this->connection->transactional(static function (Connection $connection) use ($settings, $participant): void {
            $connection->delete(ConversationTables::RECEPTION, ['participant' => $participant]);

            if (WhoCanWrite::Everyone !== $settings->whoCanWrite()) {
                $connection->insert(ConversationTables::RECEPTION, ['participant' => $participant, 'who_can_write' => $settings->whoCanWrite()->value]);
            }
        });
    }

    #[Override]
    public function forget(ParticipantId $participant): int
    {
        return (int) $this->connection->delete(ConversationTables::RECEPTION, ['participant' => $participant->value]);
    }
}
