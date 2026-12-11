<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Tests\Unit\Infrastructure\Follow;

use DateTimeImmutable;
use Phil\FollowBundle\Application\Activities;
use Phil\FollowBundle\Application\Handler\FanOutActivityHandler;
use Phil\FollowBundle\Domain\Contract\ActivityRepository;
use Phil\FollowBundle\Domain\Model\Activity;
use Phil\SeriesBundle\Domain\Event\EntryAdded;
use Phil\SeriesBundle\Infrastructure\Follow\NotifySeriesFollowers;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

#[CoversClass(NotifySeriesFollowers::class)]
final class NotifySeriesFollowersTest extends TestCase
{
    private const string SERIES = '01JKS00000000000000000000A';

    private const string ENTRY = '01JKE00000000000000000000A';

    public function testAnActivityIsPublishedOnTheSeriesUnderTheEntrysIdentifier(): void
    {
        $recorded = [];
        $notify = new NotifySeriesFollowers($this->activities($recorded));

        $notify(new EntryAdded(self::SERIES, self::ENTRY, 'lesson', 'l1'));

        self::assertCount(1, $recorded);
        self::assertSame('series-entry:'.self::ENTRY, $recorded[0]->id);
        self::assertSame('phil_series.series', $recorded[0]->subject->type);
        self::assertSame(self::SERIES, $recorded[0]->subject->id);
        self::assertSame('entry.added', $recorded[0]->event);
        self::assertNull($recorded[0]->actor);
        self::assertSame([], $recorded[0]->mentions);
        self::assertEquals(new DateTimeImmutable('2026-12-03 10:00 UTC'), $recorded[0]->occurredAt);
    }

    public function testTheSubjectTypeOfTheApplicationIsUsed(): void
    {
        $recorded = [];
        $notify = new NotifySeriesFollowers($this->activities($recorded), 'course.series');

        $notify(new EntryAdded(self::SERIES, self::ENTRY, 'lesson', 'l1'));

        self::assertSame('course.series', $recorded[0]->subject->type);
    }

    /**
     * @param list<Activity> $recorded
     */
    private function activities(array &$recorded): Activities
    {
        $repository = self::createStub(ActivityRepository::class);
        $repository->method('record')->willReturnCallback(static function (Activity $activity) use (&$recorded): bool {
            $recorded[] = $activity;

            return true;
        });
        $bus = self::createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(static fn (object $message): Envelope => new Envelope($message));

        // The bus takes the fan-out, so the handler is never called.
        $handler = new ReflectionClass(FanOutActivityHandler::class)->newInstanceWithoutConstructor();

        return new Activities($repository, $handler, new MockClock('2026-12-03 10:00:00 UTC'), $bus);
    }
}
