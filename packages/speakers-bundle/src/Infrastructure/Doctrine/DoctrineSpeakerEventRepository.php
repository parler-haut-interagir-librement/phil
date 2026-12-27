<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Override;
use Phil\SpeakersBundle\Domain\Contract\SpeakerEventRepository;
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
    public function save(SpeakerEvent $event): void
    {
        $this->entityManager->persist($event);
        $this->entityManager->flush();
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
