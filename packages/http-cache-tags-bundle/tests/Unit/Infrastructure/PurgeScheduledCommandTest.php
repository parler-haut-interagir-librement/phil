<?php

declare(strict_types=1);

namespace Phil\HttpCacheTagsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Phil\HttpCacheTagsBundle\Application\CacheTagPurger;
use Phil\HttpCacheTagsBundle\Application\CacheTagResolver;
use Phil\HttpCacheTagsBundle\Application\Invalidator;
use Phil\HttpCacheTagsBundle\Application\ScheduledChanges;
use Phil\HttpCacheTagsBundle\Domain\ValueObject\CacheTag;
use Phil\HttpCacheTagsBundle\Infrastructure\Cache\CachePurgeCursor;
use Phil\HttpCacheTagsBundle\Infrastructure\Console\PurgeScheduledCommand;
use Phil\HttpCacheTagsBundle\Infrastructure\Purger\PurgeFailed;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\BufferedOutput;

#[CoversClass(PurgeScheduledCommand::class)]
final class PurgeScheduledCommandTest extends TestCase
{
    public function testTheEntitiesChangedWithinTheWindowArePurged(): void
    {
        $purger = $this->purger();
        $schedule = $this->schedule();
        $command = new PurgeScheduledCommand($this->invalidator($purger), [$schedule, $schedule], new MockClock('2026-12-17 12:00:00+00:00'));
        $output = new BufferedOutput();

        self::assertSame(Command::SUCCESS, $command($output));
        self::assertSame("4 scheduled changes, 3 tags purged.\n", $output->fetch());
        self::assertSame([['page:1', 'page-list', 'page:2']], $purger->purged);
        self::assertEquals([[new DateTimeImmutable('2026-12-17 11:55:00+00:00'), new DateTimeImmutable('2026-12-17 12:00:00+00:00')], [new DateTimeImmutable('2026-12-17 11:55:00+00:00'), new DateTimeImmutable('2026-12-17 12:00:00+00:00')]], $schedule->asked);

        self::assertSame(Command::SUCCESS, $command($output, 60));
        self::assertSame(Command::SUCCESS, $command($output, 86_400));
        self::assertEquals([new DateTimeImmutable('2026-12-17 11:59:00+00:00'), new DateTimeImmutable('2026-12-16 12:00:00+00:00')], [$schedule->asked[2][0], $schedule->asked[4][0]]);
    }

    public function testTheWindowGoesBackToTheLastSuccessfulRun(): void
    {
        $cursor = $this->cursor();
        $clock = new MockClock('2026-12-17 12:00:00+00:00');
        $schedule = $this->schedule();
        $command = new PurgeScheduledCommand($this->invalidator($this->purger()), [$schedule], $clock, $cursor);
        $output = new BufferedOutput();

        $command($output);
        $clock->modify('+1 minute');
        $command($output);
        // Stopped for nine minutes.
        $clock->modify('+9 minutes');
        $command($output);

        self::assertEquals([
            [new DateTimeImmutable('2026-12-17 11:55:00+00:00'), new DateTimeImmutable('2026-12-17 12:00:00+00:00')],
            [new DateTimeImmutable('2026-12-17 11:56:00+00:00'), new DateTimeImmutable('2026-12-17 12:01:00+00:00')],
            [new DateTimeImmutable('2026-12-17 12:00:00+00:00'), new DateTimeImmutable('2026-12-17 12:10:00+00:00')],
        ], $schedule->asked);
        self::assertSame(str_repeat("2 scheduled changes, 3 tags purged.\n", 3), $output->fetch());
    }

    public function testAPurgeTheCacheRefusedIsAskedAgainWhole(): void
    {
        $cursor = $this->cursor();
        $clock = new MockClock('2026-12-17 12:00:00+00:00');
        $schedule = $this->schedule();
        $refusing = new class implements CacheTagPurger {
            public function purge(array $tags): void
            {
                throw new PurgeFailed('Varnish is down.');
            }
        };
        $command = fn (CacheTagPurger $purger): PurgeScheduledCommand => new PurgeScheduledCommand($this->invalidator($purger), [$schedule], $clock, $cursor);

        $command($this->purger())(new BufferedOutput());
        $clock->modify('+2 minutes');

        try {
            $command($refusing)(new BufferedOutput());
            self::fail('The refusal of the cache was hidden.');
        } catch (PurgeFailed) {
        }

        $clock->modify('+301 seconds');
        $command($this->purger())(new BufferedOutput());

        self::assertEquals(new DateTimeImmutable('2026-12-17 11:59:00+00:00'), $schedule->asked[2][0]);
    }

    public function testAStopOfMoreThanADayPurgesTheLastDayAndSaysSo(): void
    {
        $schedule = $this->schedule();
        $output = new BufferedOutput();
        $now = new DateTimeImmutable('2026-12-17 12:00:00+00:00');

        foreach (['2026-12-16 12:00:30+00:00' => false, '2026-12-16 12:00:00+00:00' => false, '2026-12-16 11:59:59+00:00' => true] as $last => $warned) {
            $cursor = $this->cursor(new DateTimeImmutable($last));

            self::assertSame(Command::SUCCESS, new PurgeScheduledCommand($this->invalidator($this->purger()), [$schedule], new MockClock($now), $cursor)($output));
            self::assertSame(($warned ? "The last successful run is more than a day old: only the changes of the last 24 hours are purged. Clear the HTTP cache.\n" : '')."2 scheduled changes, 3 tags purged.\n", $output->fetch());
            self::assertEquals($now, $cursor->last());
        }

        self::assertEquals(array_fill(0, 3, new DateTimeImmutable('2026-12-16 12:00:00+00:00')), array_column($schedule->asked, 0));
    }

    public function testWithoutAScheduleTheCommandSaysSo(): void
    {
        $purger = $this->purger();
        $output = new BufferedOutput();

        self::assertSame(Command::SUCCESS, new PurgeScheduledCommand($this->invalidator($purger), [], new MockClock())($output));
        self::assertSame(["No ScheduledChanges service was found: nothing scheduled is purged.\n", []], [$output->fetch(), $purger->purged]);

        $cursor = $this->cursor();
        new PurgeScheduledCommand($this->invalidator($purger), [], new MockClock(), $cursor)($output);
        self::assertNull($cursor->last(), 'A service added later finds the whole window.');
    }

    public function testWithoutAClockNothingIsAsked(): void
    {
        $purger = $this->purger();
        $schedule = $this->schedule();
        $output = new BufferedOutput();

        self::assertSame(Command::FAILURE, new PurgeScheduledCommand($this->invalidator($purger), [$schedule], null)($output));
        self::assertSame(["The command reads the time from a PSR-20 clock: run \"composer require symfony/clock\".\n", [], []], [$output->fetch(), $schedule->asked, $purger->purged]);
    }

    public function testTheWindowIsBounded(): void
    {
        $purger = $this->purger();
        $schedule = $this->schedule();
        $command = new PurgeScheduledCommand($this->invalidator($purger), [$schedule], new MockClock());

        foreach ([59, 86_401, 0, -300] as $window) {
            $output = new BufferedOutput();
            self::assertSame(Command::INVALID, $command($output, $window));
            self::assertSame(\sprintf("The window is 60 to 86 400 seconds; %d is not.\n", $window), $output->fetch());
        }

        self::assertSame([[], []], [$schedule->asked, $purger->purged]);
    }

    /**
     * @return CacheTagPurger&object{purged: list<list<string>>}
     */
    private function purger(): CacheTagPurger
    {
        return new class implements CacheTagPurger {
            /** @var list<list<string>> */
            public array $purged = [];

            public function purge(array $tags): void
            {
                $this->purged[] = array_map(static fn (CacheTag $tag): string => $tag->value, $tags);
            }
        };
    }

    private function cursor(?DateTimeImmutable $last = null): CachePurgeCursor
    {
        $cursor = new CachePurgeCursor(new ArrayAdapter());

        if ($last instanceof DateTimeImmutable) {
            $cursor->advance($last);
        }

        return $cursor;
    }

    private function invalidator(CacheTagPurger $purger): Invalidator
    {
        return new Invalidator($purger, [new class implements CacheTagResolver {
            public function tagsFor(object $entity): iterable
            {
                return $entity instanceof stdClass && \is_int($entity->id ?? null) ? ['page:'.$entity->id, 'page-list'] : [];
            }
        }]);
    }

    /**
     * @return ScheduledChanges&object{asked: list<array{DateTimeImmutable, DateTimeImmutable}>}
     */
    private function schedule(): ScheduledChanges
    {
        return new class implements ScheduledChanges {
            /** @var list<array{DateTimeImmutable, DateTimeImmutable}> */
            public array $asked = [];

            public function changedBetween(DateTimeImmutable $since, DateTimeImmutable $until): iterable
            {
                $this->asked[] = [$since, $until];
                $first = new stdClass();
                $first->id = 1;

                $second = new stdClass();
                $second->id = 2;

                yield $first;
                yield $second;
            }
        };
    }

    public function testTheWindowLastsItsLengthWhenTheClocksGoBack(): void
    {
        $schedule = $this->schedule();
        $clock = new MockClock(new DateTimeImmutable('2026-11-01T01:10:00-05:00')->setTimezone(new DateTimeZone('America/Toronto')));

        new PurgeScheduledCommand($this->invalidator($this->purger()), [$schedule], $clock)(new BufferedOutput(), 1_800);

        self::assertSame($clock->now()->getTimestamp() - 1_800, $schedule->asked[0][0]->getTimestamp());
    }
}
