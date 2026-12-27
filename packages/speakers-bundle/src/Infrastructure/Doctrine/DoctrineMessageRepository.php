<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\SpeakersBundle\Domain\Contract\MessageRepository;
use Phil\SpeakersBundle\Domain\Model\AttendeeMessage;
use Phil\SpeakersBundle\Domain\Model\MessageDelivery;
use Phil\SpeakersBundle\Domain\Model\Talk;
use Phil\SpeakersBundle\Domain\Text;

/**
 * The messages in the table `phil_speakers_message`, and whom each was sent to in `phil_speakers_delivery`.
 */
final readonly class DoctrineMessageRepository implements MessageRepository
{
    private LockedRow $rows;

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
        $this->rows = new LockedRow($entityManager);
    }

    #[Override]
    public function add(AttendeeMessage $message, int $max): bool
    {
        return $this->rows->with(Talk::class, $message->talk, 'talk', function () use ($message, $max): bool {
            if (($this->counts([$message->talk])[$message->talk] ?? 0) >= $max) {
                return false;
            }

            $this->entityManager->persist($message);

            return true;
        });
    }

    #[Override]
    public function get(string $id): ?AttendeeMessage
    {
        return Text::isKey($id) ? $this->entityManager->getRepository(AttendeeMessage::class)->findOneBy(['id' => $id]) : null;
    }

    #[Override]
    public function counts(array $talks): array
    {
        if ([] === $talks) {
            return [];
        }

        /** @var list<array{talk: string, number: int|string}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('m.talk', 'COUNT(m.id) AS number')
            ->from(AttendeeMessage::class, 'm')
            ->where('m.talk IN (:talks)')
            ->setParameter('talks', $talks)
            ->groupBy('m.talk')
            ->getQuery()
            ->getArrayResult();

        return array_map(intval(...), array_column($rows, 'number', 'talk'));
    }

    #[Override]
    public function ofSpeaker(string $speaker): array
    {
        return !Text::isKey($speaker) ? [] : $this->entityManager->getRepository(AttendeeMessage::class)->findBy(['speaker' => strtolower($speaker)], ['sentAt' => 'ASC', 'id' => 'ASC']);
    }

    #[Override]
    public function remove(string $id): bool
    {
        return 0 < $this->removeWhere('id = ?', $id, ParameterType::STRING);
    }

    #[Override]
    public function claim(string $message, string $attendee, DateTimeImmutable $now): bool
    {
        $connection = $this->entityManager->getConnection();

        // Read first, so that a message handled again does not fail a statement inside a transaction already open.
        if (false !== $connection->fetchOne('SELECT 1 FROM '.$this->table(MessageDelivery::class).' WHERE message_id = ? AND attendee = ?', [$message, $this->hash($attendee)])) {
            return false;
        }

        try {
            $connection->insert($this->table(MessageDelivery::class), ['message_id' => $message, 'attendee' => $this->hash($attendee), 'claimed_at' => $now], ['claimed_at' => Types::DATETIME_UTC_IMMUTABLE]);

            return true;
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }

    #[Override]
    public function release(string $message, string $attendee): void
    {
        $this->entityManager->getConnection()->delete($this->table(MessageDelivery::class), ['message_id' => $message, 'attendee' => $this->hash($attendee)]);
    }

    #[Override]
    public function purge(DateTimeImmutable $before): int
    {
        return $this->removeWhere('sent_at < ?', $before, Types::DATETIME_UTC_IMMUTABLE);
    }

    #[Override]
    public function forgetSpeaker(string $speaker): int
    {
        return Text::isKey($speaker) ? $this->removeWhere('speaker_id = ?', strtolower($speaker), ParameterType::STRING) : 0;
    }

    #[Override]
    public function forgetAttendee(string $attendee): int
    {
        return (int) $this->entityManager->getConnection()->delete($this->table(MessageDelivery::class), ['attendee' => $this->hash($attendee)]);
    }

    /**
     * The table as the application maps it, which may rename it.
     *
     * @param class-string $class
     */
    private function table(string $class): string
    {
        return $this->entityManager->getClassMetadata($class)->getTableName();
    }

    /**
     * The identifier as the table keeps it: of one length, whatever bytes the application's own holds.
     */
    private function hash(string $attendee): string
    {
        return hash('sha256', $attendee);
    }

    /**
     * @param literal-string $where
     */
    private function removeWhere(string $where, DateTimeImmutable|string $value, ParameterType|string $type): int
    {
        $connection = $this->entityManager->getConnection();
        $removed = $connection->transactional(function () use ($connection, $where, $value, $type): int {
            $connection->executeStatement('DELETE FROM '.$this->table(MessageDelivery::class).' WHERE message_id IN (SELECT id FROM '.$this->table(AttendeeMessage::class).' WHERE '.$where.')', [$value], [$type]);

            return (int) $connection->executeStatement('DELETE FROM '.$this->table(AttendeeMessage::class).' WHERE '.$where, [$value], [$type]);
        });

        foreach ($this->entityManager->getUnitOfWork()->getIdentityMap()[AttendeeMessage::class] ?? [] as $message) {
            $this->entityManager->detach($message);
        }

        return $removed;
    }
}
