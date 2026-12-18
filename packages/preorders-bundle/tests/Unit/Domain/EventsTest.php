<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\Ddd\Event\DomainEvent;
use Phil\PreordersBundle\Domain\Event\PreorderEvent;
use Phil\PreordersBundle\Domain\Event\PreorderPlaced;
use Phil\PreordersBundle\Domain\Event\ReleaseLockMoved;
use Phil\PreordersBundle\Domain\Event\ReleaseOut;
use Phil\PreordersBundle\Domain\Event\ReleasePostponed;
use Phil\PreordersBundle\Domain\Event\ReleaseReopened;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PreorderEvent::class)]
#[CoversClass(ReleaseLockMoved::class)]
#[CoversClass(ReleaseOut::class)]
#[CoversClass(ReleasePostponed::class)]
#[CoversClass(ReleaseReopened::class)]
final class EventsTest extends TestCase
{
    /**
     * @return iterable<string, array{DomainEvent}>
     */
    public static function events(): iterable
    {
        $at = new DateTimeImmutable('2026-12-01 10:00 UTC');
        $other = new DateTimeImmutable('2027-03-01 UTC');

        yield 'pre-order' => [new PreorderPlaced('1', 'deck', $at)];
        yield 'lock moved' => [new ReleaseLockMoved('deck', $other, $other, $at)];
        yield 'out' => [new ReleaseOut('deck', $at)];
        yield 'postponed' => [new ReleasePostponed('deck', $other, $other, $at)];
        yield 'reopened' => [new ReleaseReopened('deck', $at, $other)];
    }

    #[DataProvider('events')]
    public function testAnEventOccurredWhenTheBundleDispatchedIt(DomainEvent $event): void
    {
        self::assertEquals(new DateTimeImmutable('2026-12-01 10:00 UTC'), $event->occurredAt());
    }
}
