<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Infrastructure\Doctrine;

use Closure;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Override;
use Phil\SpeakersBundle\Domain\Contract\SpeakerEventRepository;
use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\Exception\NotFound;
use Phil\SpeakersBundle\Domain\Model\Participation;
use Phil\SpeakersBundle\Domain\Model\RoomNote;
use Phil\SpeakersBundle\Domain\Model\SpeakerEvent;
use Phil\SpeakersBundle\Domain\Model\Talk;
use Phil\SpeakersBundle\Domain\Text;
use Phil\SpeakersBundle\Domain\ValueObject\EventRemains;

/**
 * The events in the table `phil_speakers_event`.
 */
final readonly class DoctrineSpeakerEventRepository implements SpeakerEventRepository
{
    private LockedRow $rows;

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
        $this->rows = new LockedRow($entityManager);
    }

    #[Override]
    public function get(string $id): ?SpeakerEvent
    {
        return $this->many([$id])[$id] ?? null;
    }

    #[Override]
    public function many(array $ids): array
    {
        /** @var list<SpeakerEvent> $events */
        $events = $this->entityManager->createQueryBuilder()
            ->select('e')
            ->from(SpeakerEvent::class, 'e')
            ->where('e.id IN (:ids)')
            ->setParameter('ids', array_values(array_filter($ids, Text::isKey(...))))
            ->getQuery()
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();

        return array_column($events, null, 'id');
    }

    #[Override]
    public function add(SpeakerEvent $event): SpeakerEvent
    {
        $metadata = $this->entityManager->getClassMetadata(SpeakerEvent::class);
        $row = [];
        $types = [];

        foreach ($metadata->fieldMappings as $field => $mapping) {
            $row[$mapping->columnName] = $metadata->getFieldValue($event, $field);
            $types[$mapping->columnName] = $mapping->type;
        }

        $connection = $this->entityManager->getConnection();

        try {
            // Not persist(): a key already taken closes the entity manager, and loses what the caller has yet to flush.
            // The transaction, a savepoint inside the caller's, is what PostgreSQL needs to go on after the failure.
            $connection->transactional(static fn (): int|string => $connection->insert($metadata->getTableName(), $row, $types));
        } catch (UniqueConstraintViolationException) {
            // The key is the only unique constraint: another request added the event since it was looked for.
            throw InputRefused::because(Refusal::EventBusy);
        }

        return $this->get($event->id) ?? throw InputRefused::because(Refusal::EventBusy);
    }

    #[Override]
    public function change(SpeakerEvent $read, Closure $change): SpeakerEvent
    {
        // The row read under the lock goes into the same object.
        $before = clone $read;

        try {
            return $this->rows->with(SpeakerEvent::class, $read->id, 'event', static function (SpeakerEvent $event) use ($before, $change): SpeakerEvent {
                if (!$event->isSameAs($before)) {
                    throw InputRefused::because(Refusal::EventBusy);
                }

                $change($event);

                return $event;
            });
        } catch (NotFound) {
            throw InputRefused::because(Refusal::EventBusy);
        }
    }

    #[Override]
    public function remove(string $id): ?EventRemains
    {
        try {
            return $this->rows->with(SpeakerEvent::class, $id, 'event', function (SpeakerEvent $event): EventRemains {
                $held = new HeldRows($this->entityManager);
                $talks = $held->lockTalksOf($event->id);
                $slides = $held->removeOfTalks($talks);
                $invitations = array_values(array_filter(array_map(
                    static fn (Participation $one): ?string => $one->invitation(),
                    $this->entityManager->getRepository(Participation::class)->findBy(['event' => $event->id]),
                ), \is_string(...)));

                foreach ([Talk::class, Participation::class, RoomNote::class] as $class) {
                    $held->delete($class, 'event', [$event->id]);
                }

                $this->entityManager->remove($event);

                return new EventRemains($talks, $slides, $invitations);
            });
        } catch (NotFound) {
            return null;
        }
    }
}
