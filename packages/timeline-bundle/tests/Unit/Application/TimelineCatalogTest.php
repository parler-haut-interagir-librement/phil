<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Tests\Unit\Application;

use Phil\TimelineBundle\Application\TimelineCatalog;
use Phil\TimelineBundle\Domain\Exception\InvalidDate;
use Phil\TimelineBundle\Domain\Exception\InvalidTimeline;
use Phil\TimelineBundle\Domain\Exception\TimelineNotFound;
use Phil\TimelineBundle\Domain\ValueObject\Era;
use Phil\TimelineBundle\Domain\ValueObject\Thread;
use Phil\TimelineBundle\Domain\ValueObject\Timeline;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TimelineCatalog::class)]
final class TimelineCatalogTest extends TestCase
{
    public function testTheTimelinesOfTheConfigurationAreRead(): void
    {
        $catalog = TimelineCatalog::fromConfig([
            'career' => [
                'title' => 'Career',
                'sources' => ['entered'],
                'max_entries' => 50,
                'threads' => ['work' => 'Work', 2020 => 'The year'],
                'eras' => [
                    ['id' => 'now', 'title' => 'Now', 'start' => '2020', 'end' => null, 'thread' => 'work'],
                    ['id' => 'studies', 'title' => 'Studies', 'start' => '1994', 'end' => '1999', 'thread' => null],
                ],
            ],
            'world' => ['title' => 'World', 'sources' => ['a', 'b'], 'max_entries' => 500, 'threads' => [], 'eras' => []],
        ]);

        self::assertSame(['career', 'world'], $catalog->names());
        self::assertTrue($catalog->has('career'));
        self::assertFalse($catalog->has('other'));
        $career = $catalog->get('career');
        self::assertSame(['Career', ['entered'], 50], [$career->title, $career->sources, $career->maxEntries]);
        self::assertSame(['work', '2020'], array_map(static fn (Thread $thread): string => $thread->id, $career->threads));
        self::assertSame(['Work', 'The year'], array_map(static fn (Thread $thread): string => $thread->label, $career->threads));
        self::assertSame(['studies', 'now'], array_map(static fn (Era $era): string => $era->id, $career->eras));
        self::assertSame(['1994', '1999', null], [$career->eras[0]->start->toString(), $career->eras[0]->end?->toString(), $career->eras[0]->thread]);
        self::assertSame(['2020', null, 'work'], [$career->eras[1]->start->toString(), $career->eras[1]->end, $career->eras[1]->thread]);
        self::assertSame('Now', $career->eras[1]->title);
        self::assertSame(['a', 'b'], $catalog->get('world')->sources);
    }

    public function testAWrongDateOfAnEraIsRefused(): void
    {
        $this->expectException(InvalidDate::class);

        TimelineCatalog::fromConfig(['t' => ['title' => 'T', 'sources' => ['a'], 'max_entries' => 5, 'threads' => [], 'eras' => [
            ['id' => 'e', 'title' => 'E', 'start' => '2020', 'end' => 'soon', 'thread' => null],
        ]]]);
    }

    public function testTwoTimelinesOfTheSameNameAreRefused(): void
    {
        $this->expectException(InvalidTimeline::class);
        $this->expectExceptionMessageIsOrContains('Two timelines are named "t".');

        new TimelineCatalog([new Timeline('t', 'T', ['a']), new Timeline('t', 'U', ['a'])]);
    }

    public function testATimelineNotDeclaredIsNotFound(): void
    {
        $this->expectException(TimelineNotFound::class);
        $this->expectExceptionMessageIsOrContains('No timeline is named "t".');

        new TimelineCatalog()->get('t');
    }
}
