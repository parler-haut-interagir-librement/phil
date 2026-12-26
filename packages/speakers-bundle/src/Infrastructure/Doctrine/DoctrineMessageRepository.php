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

/**
 * The messages in the table `phil_speakers_message`, and whom each was sent to in `phil_speakers_delivery`.
 */
final readonly class DoctrineMessageRepository implements MessageRepository
{
    private const string MESSAGES = AttendeeMessage::TABLE;

    private const string DELIVERIES = MessageDelivery::TABLE;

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
        return $this->entityManager->getRepository(AttendeeMessage::class)->findOneBy(['id' => $id]);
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
        return $this->entityManager->getRepository(AttendeeMessage::class)->findBy(['speaker' => strtolower($speaker)], ['sentAt' => 'ASC', 'id' => 'ASC']);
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
        if (false !== $connection->fetchOne('SELECT 1 FROM '.self::DELIVERIES.' WHERE message_id = ? AND attendee = ?', [$message, self::hash($attendee)])) {
            return false;
        }

        try {
            $connection->insert(self::DELIVERIES, ['message_id' => $message, 'attendee' => self::hash($attendee), 'claimed_at' => $now], ['claimed_at' => Types::DATETIME_UTC_IMMUTABLE]);

            return true;
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }

    #[Override]
    public function release(string $message, string $attendee): void
    {
        $this->entityManager->getConnection()->delete(self::DELIVERIES, ['message_id' => $message, 'attendee' => self::hash($attendee)]);
    }

    #[Override]
    public function purge(DateTimeImmutable $before): int
    {
        return $this->removeWhere('sent_at < ?', $before, Types::DATETIME_UTC_IMMUTABLE);
    }

    #[Override]
    public function forgetSpeaker(string $speaker): int
    {
        return $this->removeWhere('speaker_id = ?', strtolower($speaker), ParameterType::STRING);
    }

    #[Override]
    public function forgetAttendee(string $attendee): int
    {
        return (int) $this->entityManager->getConnection()->delete(self::DELIVERIES, ['attendee' => self::hash($attendee)]);
    }

    /**
     * The identifier as the table keeps it: of one length, and told from another that differs by its case alone, which
     * MySQL does not do by default.
     */
    private static function hash(string $attendee): string
    {
        return hash('sha256', $attendee);
    }

    /**
     * @param literal-string $where
     */
    private function removeWhere(string $where, DateTimeImmutable|string $value, ParameterType|string $type): int
    {
        $connection = $this->entityManager->getConnection();
        $removed = $connection->transactional(static function () use ($connection, $where, $value, $type): int {
            $connection->executeStatement('DELETE FROM '.self::DELIVERIES.' WHERE message_id IN (SELECT id FROM '.self::MESSAGES.' WHERE '.$where.')', [$value], [$type]);

            return (int) $connection->executeStatement('DELETE FROM '.self::MESSAGES.' WHERE '.$where, [$value], [$type]);
        });

        foreach ($this->entityManager->getUnitOfWork()->getIdentityMap()[AttendeeMessage::class] ?? [] as $message) {
            $this->entityManager->detach($message);
        }

        return $removed;
    }
}
