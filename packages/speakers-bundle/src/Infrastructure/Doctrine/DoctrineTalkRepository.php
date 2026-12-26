<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Infrastructure\Doctrine;

use Closure;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Override;
use Phil\SpeakersBundle\Domain\Contract\TalkRepository;
use Phil\SpeakersBundle\Domain\Exception\NotFound;
use Phil\SpeakersBundle\Domain\Model\AttendeeMessage;
use Phil\SpeakersBundle\Domain\Model\Feedback;
use Phil\SpeakersBundle\Domain\Model\MessageDelivery;
use Phil\SpeakersBundle\Domain\Model\RoomNote;
use Phil\SpeakersBundle\Domain\Model\Slides;
use Phil\SpeakersBundle\Domain\Model\Talk;
use Phil\SpeakersBundle\Domain\Model\TalkSpeaker;

/**
 * The talks and what they hold, in the tables `phil_speakers_talk`, `phil_speakers_talk_speaker`,
 * `phil_speakers_slides` and `phil_speakers_room_note`.
 */
final readonly class DoctrineTalkRepository implements TalkRepository
{
    private LockedRow $rows;

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
        $this->rows = new LockedRow($entityManager);
    }

    #[Override]
    public function add(Talk $talk, array $speakers): void
    {
        $this->entityManager->persist($talk);
        $this->persistSpeakers($talk->id, $speakers);
        $this->entityManager->flush();
    }

    #[Override]
    public function get(string $id): ?Talk
    {
        $talk = $this->select()->where('t.id = :id')->setParameter('id', strtolower($id))->getQuery()->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult();

        return $talk instanceof Talk ? $talk : null;
    }

    #[Override]
    public function many(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        /** @var list<Talk> */
        return $this->select()->where('t.id IN (:ids)')->setParameter('ids', array_map(strtolower(...), $ids))->getQuery()->setHint(Query::HINT_REFRESH, true)->getResult();
    }

    #[Override]
    public function ofEvent(string $event): array
    {
        /** @var list<Talk> */
        return $this->select()
            ->addSelect('CASE WHEN t.startsAt IS NULL THEN 1 ELSE 0 END AS HIDDEN unscheduled')
            ->where('t.event = :event')
            ->setParameter('event', $event)
            ->orderBy('unscheduled', 'ASC')
            ->addOrderBy('t.startsAt', 'ASC')
            ->addOrderBy('t.title', 'ASC')
            ->addOrderBy('t.id', 'ASC')
            ->getQuery()
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();
    }

    #[Override]
    public function ofSpeaker(string $speaker): array
    {
        /** @var list<Talk> */
        return $this->select()
            ->addSelect('CASE WHEN t.startsAt IS NULL THEN 1 ELSE 0 END AS HIDDEN unscheduled')
            ->where('t.id IN (SELECT ts.talk FROM '.TalkSpeaker::class.' ts WHERE ts.speaker = :speaker)')
            ->setParameter('speaker', strtolower($speaker))
            ->orderBy('unscheduled', 'ASC')
            ->addOrderBy('t.startsAt', 'DESC')
            ->addOrderBy('t.id', 'ASC')
            ->getQuery()
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();
    }

    #[Override]
    public function speakers(array $talks): array
    {
        if ([] === $talks) {
            return [];
        }

        /** @var list<array{talk: string, speaker: string}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('ts.talk', 'ts.speaker')
            ->from(TalkSpeaker::class, 'ts')
            ->where('ts.talk IN (:talks)')
            ->setParameter('talks', $talks)
            ->orderBy('ts.place', 'ASC')
            ->addOrderBy('ts.speaker', 'ASC')
            ->getQuery()
            ->getArrayResult();
        $speakers = [];

        foreach ($rows as $row) {
            $speakers[$row['talk']][] = $row['speaker'];
        }

        return $speakers;
    }

    #[Override]
    public function change(string $id, Closure $change): Talk
    {
        return $this->rows->with(Talk::class, strtolower($id), 'talk', static function (Talk $talk) use ($change): Talk {
            $change($talk);

            return $talk;
        });
    }

    #[Override]
    public function assign(string $talk, array $speakers): void
    {
        $this->rows->with(Talk::class, strtolower($talk), 'talk', function (Talk $talk) use ($speakers): void {
            $this->delete(TalkSpeaker::class, 'e.talk = :value', $talk->id);
            $this->forget(TalkSpeaker::class);
            $this->persistSpeakers($talk->id, $speakers);
        });
    }

    #[Override]
    public function withdraw(string $speaker, ?string $event = null): void
    {
        $query = $this->entityManager->createQueryBuilder()
            ->delete(TalkSpeaker::class, 'ts')
            ->where('ts.speaker = :speaker')
            ->setParameter('speaker', strtolower($speaker));

        if (null !== $event) {
            $query->andWhere('ts.talk IN (SELECT t.id FROM '.Talk::class.' t WHERE t.event = :event)')->setParameter('event', $event);
        }

        $query->getQuery()->execute();
        $this->forget(TalkSpeaker::class);
    }

    #[Override]
    public function remove(string $id): bool
    {
        try {
            return $this->rows->with(Talk::class, strtolower($id), 'talk', function (Talk $talk): bool {
                $this->delete(MessageDelivery::class, 'e.message IN (SELECT m.id FROM '.AttendeeMessage::class.' m WHERE m.talk = :value)', $talk->id);

                foreach ([AttendeeMessage::class, Feedback::class, Slides::class, TalkSpeaker::class] as $held) {
                    $this->delete($held, 'e.talk = :value', $talk->id);
                    $this->forget($held);
                }

                $this->entityManager->remove($talk);

                return true;
            });
        } catch (NotFound) {
            return false;
        }
    }

    #[Override]
    public function addSlides(Slides $slides, int $max): bool
    {
        return $this->rows->with(Talk::class, $slides->talk, 'talk', function () use ($slides, $max): bool {
            if (\count($this->slidesOf([$slides->talk])[$slides->talk] ?? []) >= $max) {
                return false;
            }

            $this->entityManager->persist($slides);

            return true;
        });
    }

    #[Override]
    public function slides(string $id): ?Slides
    {
        return $this->entityManager->getRepository(Slides::class)->findOneBy(['id' => strtolower($id)]);
    }

    #[Override]
    public function slidesOf(array $talks): array
    {
        if ([] === $talks) {
            return [];
        }

        $slides = [];

        foreach ($this->entityManager->getRepository(Slides::class)->findBy(['talk' => $talks], ['addedAt' => 'ASC', 'id' => 'ASC']) as $one) {
            $slides[$one->talk][] = $one;
        }

        return $slides;
    }

    #[Override]
    public function removeSlides(string $id): bool
    {
        $deleted = $this->delete(Slides::class, 'e.id = :value', strtolower($id));
        $this->forget(Slides::class);

        return 1 === $deleted;
    }

    #[Override]
    public function saveRoomNote(RoomNote $note): void
    {
        $kept = $this->entityManager->find(RoomNote::class, ['event' => $note->event, 'room' => $note->room]);

        if ($kept instanceof RoomNote) {
            $kept->rewrite($note->note());
        } else {
            $this->entityManager->persist($note);
        }

        $this->entityManager->flush();
    }

    #[Override]
    public function removeRoomNote(string $event, string $room): void
    {
        $note = $this->entityManager->find(RoomNote::class, ['event' => $event, 'room' => $room]);

        if ($note instanceof RoomNote) {
            $this->entityManager->remove($note);
            $this->entityManager->flush();
        }
    }

    #[Override]
    public function roomNotes(string $event): array
    {
        return array_column($this->entityManager->getRepository(RoomNote::class)->findBy(['event' => $event]), null, 'room');
    }

    /**
     * @param list<string> $speakers
     */
    private function persistSpeakers(string $talk, array $speakers): void
    {
        foreach ($speakers as $place => $speaker) {
            $this->entityManager->persist(new TalkSpeaker($talk, $speaker, $place));
        }
    }

    /**
     * @param class-string   $class
     * @param literal-string $where
     */
    private function delete(string $class, string $where, string $value): int
    {
        $deleted = $this->entityManager->createQueryBuilder()->delete($class, 'e')->where($where)->setParameter('value', $value)->getQuery()->execute();

        return \is_int($deleted) ? $deleted : 0;
    }

    /**
     * Lets go of the entities a DELETE removed behind the entity manager.
     *
     * @param class-string $class
     */
    private function forget(string $class): void
    {
        foreach ($this->entityManager->getUnitOfWork()->getIdentityMap()[$class] ?? [] as $entity) {
            $this->entityManager->detach($entity);
        }
    }

    private function select(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()->select('t')->from(Talk::class, 't');
    }
}
