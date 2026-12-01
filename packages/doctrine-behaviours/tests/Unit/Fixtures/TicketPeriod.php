<?php

declare(strict_types=1);

namespace Phil\DoctrineBehaviours\Tests\Unit\Fixtures;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Phil\DoctrineBehaviours\Tests\Unit\Fixtures\Entity\Ticket;
use Symfony\Component\Uid\UuidV7;

/**
 * Tickets made on either side of the month of November 2026, to the millisecond, and the search of a period by their
 * key, as doc/dated-identifier.md writes it: from the lowest identifier of the first millisecond, up to the lowest of
 * the first millisecond after the period, excluded.
 */
final class TicketPeriod
{
    /**
     * The moments the tickets are made at, by subject, in an order that is not the order of time.
     */
    public const array MOMENTS = [
        'december' => '2026-12-01 00:00:00.000 UTC',
        'first' => '2026-11-01 00:00:00.000 UTC',
        'october' => '2026-10-31 23:59:59.999 UTC',
        'middle' => '2026-11-15 12:34:56.789 UTC',
        'last' => '2026-11-30 23:59:59.999 UTC',
        'long-ago' => '2020-01-01 00:00:00.000 UTC',
        'later' => '2031-06-01 00:00:00.000 UTC',
    ];

    /**
     * The subjects inside November, in the order of time.
     */
    public const array NOVEMBER = ['first', 'middle', 'last'];

    /**
     * Every subject, in the order of time.
     */
    public const array ALL = ['long-ago', 'october', 'first', 'middle', 'last', 'december', 'later'];

    public static function persist(EntityManagerInterface $manager): void
    {
        foreach (self::MOMENTS as $subject => $moment) {
            $ticket = new Ticket($subject);
            $ticket->assignDatedId(UuidV7::generate(new DateTimeImmutable($moment)));
            $manager->persist($ticket);
        }

        $manager->flush();
        $manager->clear();
    }

    /**
     * @return list<string> the subjects of the tickets made from `$from`, included, to `$to`, excluded, in key order
     */
    public static function between(EntityManagerInterface $manager, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        [$lowest] = UuidV7::createBoundaries($from);
        [$after] = UuidV7::createBoundaries($to);

        /** @var list<string> */
        return array_column($manager->createQueryBuilder()
            ->select('t.subject')
            ->from(Ticket::class, 't')
            ->where('t.id >= :from')
            ->andWhere('t.id < :to')
            ->orderBy('t.id')
            ->setParameter('from', $lowest->toRfc4122())
            ->setParameter('to', $after->toRfc4122())
            ->getQuery()
            ->getArrayResult(), 'subject');
    }

    /**
     * @return list<string> every subject, in key order
     */
    public static function inKeyOrder(EntityManagerInterface $manager): array
    {
        /** @var list<string> */
        return array_column($manager->createQueryBuilder()
            ->select('t.subject')
            ->from(Ticket::class, 't')
            ->orderBy('t.id')
            ->getQuery()
            ->getArrayResult(), 'subject');
    }
}
