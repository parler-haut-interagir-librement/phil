<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Phil\SpeakersBundle\Domain\Model\AttendeeMessage;
use Phil\SpeakersBundle\Domain\Model\Feedback;
use Phil\SpeakersBundle\Domain\Model\MessageDelivery;
use Phil\SpeakersBundle\Domain\Model\Slides;
use Phil\SpeakersBundle\Domain\Model\Talk;
use Phil\SpeakersBundle\Domain\Model\TalkSpeaker;

/**
 * Removes the rows talks hold, by DELETE statements, inside the transaction of the caller, which has locked the talks:
 * nothing is added to them meanwhile.
 *
 * @internal
 */
final readonly class HeldRows
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Locks the talks of an event.
     *
     * @return list<string> their identifiers
     */
    public function lockTalksOf(string $event): array
    {
        /** @var list<Talk> $talks */
        $talks = $this->entityManager->createQueryBuilder()
            ->select('t')
            ->from(Talk::class, 't')
            ->where('t.event = :event')
            ->setParameter('event', $event)
            ->orderBy('t.id', 'ASC')
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getResult();

        return array_column($talks, 'id');
    }

    /**
     * Removes the messages, their deliveries, the feedback, the slides and the names of the speakers of talks.
     *
     * @param list<string> $talks
     *
     * @return list<Slides> those removed
     */
    public function removeOfTalks(array $talks): array
    {
        /** @var list<Slides> $slides */
        $slides = $this->entityManager->createQueryBuilder()
            ->select('s')
            ->from(Slides::class, 's')
            ->where('s.talk IN (:talks)')
            ->setParameter('talks', $talks)
            ->getQuery()
            ->getResult();
        $this->entityManager->createQueryBuilder()
            ->delete(MessageDelivery::class, 'd')
            ->where('d.message IN (SELECT m.id FROM '.AttendeeMessage::class.' m WHERE m.talk IN (:talks))')
            ->setParameter('talks', $talks)
            ->getQuery()
            ->execute();

        foreach ([AttendeeMessage::class, Feedback::class, Slides::class, TalkSpeaker::class] as $class) {
            $this->delete($class, 'talk', $talks);
        }

        return $slides;
    }

    /**
     * Deletes the rows whose field has one of the values, and lets go of the entities of the class, which the DELETE
     * went behind.
     *
     * @param class-string                  $class
     * @param 'event'|'id'|'speaker'|'talk' $field
     * @param list<string>                  $values
     */
    public function delete(string $class, string $field, array $values): int
    {
        $deleted = $this->entityManager->createQueryBuilder()
            ->delete($class, 'e')
            ->where('e.'.$field.' IN (:values)')
            ->setParameter('values', $values)
            ->getQuery()
            ->execute();
        $this->letGo($class);

        return \is_int($deleted) ? $deleted : 0;
    }

    /**
     * @param class-string $class
     */
    public function letGo(string $class): void
    {
        foreach ($this->entityManager->getUnitOfWork()->getIdentityMap()[$class] ?? [] as $entity) {
            $this->entityManager->detach($entity);
        }
    }
}
