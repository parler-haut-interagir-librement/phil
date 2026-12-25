<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Infrastructure\Doctrine;

use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Override;
use Phil\CarpoolBundle\Domain\Contract\CarpoolRepository;
use Phil\CarpoolBundle\Domain\Enum\Direction;
use Phil\CarpoolBundle\Domain\Exception\NotFound;
use Phil\CarpoolBundle\Domain\Model\CarpoolEvent;
use Phil\CarpoolBundle\Domain\Model\Ride;
use Phil\CarpoolBundle\Domain\Model\SeatRequest;
use Phil\CarpoolBundle\Domain\Model\WaitingPassenger;
use Phil\CarpoolBundle\Domain\Text;
use Symfony\Component\Uid\Uuid;
use Throwable;

/**
 * The carpools in the tables `phil_carpool_event`, `phil_carpool_ride`, `phil_carpool_request` and
 * `phil_carpool_waiting`. An event is locked by a write lock on its row; SQLite locks the whole database instead.
 */
final readonly class DoctrineCarpoolRepository implements CarpoolRepository
{
    private const array HELD = [SeatRequest::class, WaitingPassenger::class, Ride::class];

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function event(string $id): ?CarpoolEvent
    {
        return $this->eventOf($this->select(CarpoolEvent::class)->where('e.id = :id')->setParameter('id', $id)->getQuery(), $id);
    }

    #[Override]
    public function addEvent(CarpoolEvent $event): void
    {
        $this->entityManager->persist($event);
        $this->entityManager->flush();
    }

    #[Override]
    public function lock(string $event, Closure $work): mixed
    {
        return $this->entityManager->getConnection()->transactional(function () use ($event, $work): mixed {
            $query = $this->select(CarpoolEvent::class)->where('e.id = :id')->setParameter('id', $event)->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE);
            $locked = $this->eventOf($query, $event) ?? throw NotFound::of('event');

            try {
                $result = $work($locked);
                $this->entityManager->flush();
            } catch (Throwable $throwable) {
                // A change half made is never flushed later by someone else's work.
                array_map($this->forget(...), [...self::HELD, CarpoolEvent::class]);

                throw $throwable;
            }

            return $result;
        });
    }

    #[Override]
    public function add(Ride|SeatRequest|WaitingPassenger $entity): void
    {
        $this->entityManager->persist($entity);
    }

    #[Override]
    public function remove(Ride|SeatRequest|WaitingPassenger $entity): void
    {
        $this->entityManager->remove($entity);
    }

    #[Override]
    public function removeEvent(CarpoolEvent $event): void
    {
        foreach (self::HELD as $class) {
            $this->entityManager->createQueryBuilder()->delete($class, 'e')->where('e.event = :event')->setParameter('event', $event->id)->getQuery()->execute();
            $this->forget($class);
        }

        $this->entityManager->remove($event);
    }

    #[Override]
    public function endedBy(DateTimeImmutable $moment, int $limit): array
    {
        /** @var list<array{id: string}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('e.id')
            ->from(CarpoolEvent::class, 'e')
            ->where('e.endsAt <= :moment')
            ->setParameter('moment', $moment, 'datetime_utc_immutable')
            ->orderBy('e.endsAt', 'ASC')
            ->addOrderBy('e.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getArrayResult();

        return array_column($rows, 'id');
    }

    #[Override]
    public function ride(string $id): ?Ride
    {
        return $this->one(Ride::class, $id);
    }

    #[Override]
    public function rides(string $event, ?Direction $direction = null): array
    {
        $query = $this->select(Ride::class)->where('e.event = :event')->setParameter('event', $event)->orderBy('e.departsAt', 'ASC')->addOrderBy('e.id', 'ASC');

        if ($direction instanceof Direction) {
            $query->andWhere('e.direction = :direction')->setParameter('direction', $direction->value);
        }

        return $this->all($query, Ride::class);
    }

    #[Override]
    public function countRides(string $event): int
    {
        return $this->count(Ride::class, $event);
    }

    #[Override]
    public function ridesOf(string $driver, ?string $event = null): array
    {
        $query = $this->select(Ride::class)->where('e.driverKey = :key')->setParameter('key', Text::memberKey($driver))->orderBy('e.departsAt', 'ASC')->addOrderBy('e.id', 'ASC');

        return $this->all($this->ofEvent($query, $event), Ride::class);
    }

    #[Override]
    public function ridesAskedBy(string $passenger, string $event): array
    {
        $query = $this->select(Ride::class)->where('e.id IN (SELECT q.ride FROM '.SeatRequest::class.' q WHERE q.passengerKey = :key)')->setParameter('key', Text::memberKey($passenger));

        return $this->all($this->ofEvent($query, $event), Ride::class);
    }

    #[Override]
    public function request(string $id): ?SeatRequest
    {
        return $this->one(SeatRequest::class, $id);
    }

    #[Override]
    public function requestsFor(array $rides): array
    {
        if ([] === $rides) {
            return [];
        }

        $requests = [];

        foreach ($this->all($this->select(SeatRequest::class)->where('e.ride IN (:rides)')->setParameter('rides', $rides)->orderBy('e.askedAt', 'ASC')->addOrderBy('e.id', 'ASC'), SeatRequest::class) as $request) {
            $requests[$request->ride][] = $request;
        }

        return $requests;
    }

    #[Override]
    public function requestsOf(string $passenger, ?string $event = null, ?Direction $direction = null): array
    {
        $query = $this->select(SeatRequest::class)->where('e.passengerKey = :key')->setParameter('key', Text::memberKey($passenger))->orderBy('e.askedAt', 'ASC')->addOrderBy('e.id', 'ASC');

        if ($direction instanceof Direction) {
            $query->andWhere('e.ride IN (SELECT r.id FROM '.Ride::class.' r WHERE r.direction = :direction)')->setParameter('direction', $direction->value);
        }

        return $this->all($this->ofEvent($query, $event), SeatRequest::class);
    }

    #[Override]
    public function waitingPassenger(string $id): ?WaitingPassenger
    {
        return $this->one(WaitingPassenger::class, $id);
    }

    #[Override]
    public function waiting(string $event): array
    {
        return $this->all($this->select(WaitingPassenger::class)->where('e.event = :event')->setParameter('event', $event)->orderBy('e.since', 'ASC')->addOrderBy('e.id', 'ASC'), WaitingPassenger::class);
    }

    #[Override]
    public function waitingOf(string $member, ?string $event = null): array
    {
        $query = $this->select(WaitingPassenger::class)->where('e.memberKey = :key')->setParameter('key', Text::memberKey($member))->orderBy('e.since', 'ASC')->addOrderBy('e.id', 'ASC');

        return $this->all($this->ofEvent($query, $event), WaitingPassenger::class);
    }

    #[Override]
    public function countWaiting(string $event, ?Direction $direction = null): int
    {
        return $this->count(WaitingPassenger::class, $event, $direction);
    }

    /**
     * @param class-string $class
     */
    private function count(string $class, string $event, ?Direction $direction = null): int
    {
        $query = $this->entityManager->createQueryBuilder()->select('COUNT(e.id)')->from($class, 'e')->where('e.event = :event')->setParameter('event', $event);

        if ($direction instanceof Direction) {
            $query->andWhere('e.direction = :direction')->setParameter('direction', $direction->value);
        }

        return (int) $query->getQuery()->getSingleScalarResult();
    }

    private function ofEvent(QueryBuilder $query, ?string $event): QueryBuilder
    {
        return null === $event ? $query : $query->andWhere('e.event = :event')->setParameter('event', $event);
    }

    /**
     * @param class-string $class
     */
    private function select(string $class): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()->select('e')->from($class, 'e');
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T|null
     */
    private function one(string $class, string $id): ?object
    {
        // A form may post anything: PostgreSQL fails on a null byte instead of finding nothing.
        if (!Uuid::isValid($id)) {
            return null;
        }

        $found = $this->select($class)->where('e.id = :id')->setParameter('id', strtolower($id))->getQuery()->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult();

        return $found instanceof $class ? $found : null;
    }

    /**
     * What is stored, over what an earlier read left in memory: a worker keeps its entities from one message to the
     * next.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    private function all(QueryBuilder $query, string $class): array
    {
        $found = [];

        foreach ($query->getQuery()->setHint(Query::HINT_REFRESH, true)->toIterable() as $entity) {
            if ($entity instanceof $class) {
                $found[] = $entity;
            }
        }

        return $found;
    }

    /**
     * The event of that very identifier: a collation that ignores case would give another.
     *
     * @param Query<mixed, mixed> $query
     */
    private function eventOf(Query $query, string $id): ?CarpoolEvent
    {
        $event = $query->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult();

        return $event instanceof CarpoolEvent && $event->id === $id ? $event : null;
    }

    /**
     * @param class-string $class
     */
    private function forget(string $class): void
    {
        $unitOfWork = $this->entityManager->getUnitOfWork();
        $added = array_filter($unitOfWork->getScheduledEntityInsertions(), static fn (object $entity): bool => $entity instanceof $class);

        foreach ([...$unitOfWork->getIdentityMap()[$class] ?? [], ...$added] as $entity) {
            $this->entityManager->detach($entity);
        }
    }
}
