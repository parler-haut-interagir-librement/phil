<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Infrastructure\ScheduledTransitions;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\EditorialCalendar\Contract\TransitionReader;
use Phil\EditorialCalendar\Transition\PlannedTransition;
use Phil\ScheduledTransitionsBundle\Domain\Model\ScheduledTransition;
use Phil\ScheduledTransitionsBundle\Domain\Transition\TransitionStatus;

/**
 * Shows in the calendar the transitions waiting in phil/scheduled-transitions-bundle: a page unpublished at a date, an
 * event opened at another.
 */
final readonly class ScheduledTransitions implements TransitionReader
{
    private const int LIMIT = 1000;

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function between(DateTimeImmutable $from, DateTimeImmutable $to): iterable
    {
        /** @var list<ScheduledTransition> $transitions */
        $transitions = $this->entityManager->createQueryBuilder()
            ->select('transition')
            ->from(ScheduledTransition::class, 'transition')
            ->where('transition.status = :pending')
            ->andWhere('transition.dueAt >= :from')
            ->andWhere('transition.dueAt < :to')
            ->setParameter('pending', TransitionStatus::Pending->value)
            ->setParameter('from', self::utc($from))
            ->setParameter('to', self::utc($to))
            ->orderBy('transition.dueAt', 'ASC')
            ->addOrderBy('transition.id', 'ASC')
            ->setMaxResults(self::LIMIT)
            ->getQuery()
            ->getResult();

        foreach ($transitions as $transition) {
            yield new PlannedTransition($transition->resource(), $transition->transition(), $transition->dueAt());
        }
    }

    /**
     * That bundle keeps the wall clock of UTC in a column without a time zone.
     */
    private static function utc(DateTimeImmutable $moment): string
    {
        return $moment->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
