<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\SeriesBundle\Application\Ordering;
use Phil\SeriesBundle\Domain\Model\Entry;
use Phil\SeriesBundle\Domain\Model\Season;
use Phil\SeriesBundle\Domain\ValueObject\Target;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Ordering::class)]
final class OrderingTest extends TestCase
{
    private const string S = '01JKS00000000000000000000A';

    private function entry(string $letter, int $position, ?string $seasonId = null): Entry
    {
        $entry = new Entry('01JKE00000000000000000000'.$letter, self::S, new Target('lesson', $letter), 'Lesson '.$letter, $position, new DateTimeImmutable('2026-12-03 UTC'));
        $entry->place($position, $seasonId);

        return $entry;
    }

    /**
     * @param list<Entry> $entries
     */
    private function titles(array $entries): string
    {
        return implode(' ', array_map(static fn (Entry $entry): string => $entry->target()->id, $entries));
    }

    public function testAnItemMovesBeforeOrAfterItsAnchor(): void
    {
        [$a, $b, $c] = [$this->entry('A', 1), $this->entry('B', 2), $this->entry('C', 3)];

        self::assertSame('C A B', $this->titles(Ordering::moved([$a, $b, $c], $c, $a, false)));
        self::assertSame('A C B', $this->titles(Ordering::moved([$a, $b, $c], $c, $a, true)));
        self::assertSame('B C A', $this->titles(Ordering::moved([$a, $b, $c], $a, $c, true)));
        self::assertSame('B A C', $this->titles(Ordering::moved([$a, $b, $c], $a, $c, false)));
        self::assertSame('B C', $this->titles(Ordering::moved([$a, $b, $c], $a, $this->entry('D', 4), true)));
    }

    public function testTheItemsArePlacedFromOne(): void
    {
        [$a, $b, $c] = [$this->entry('A', 1, '01JKP00000000000000000000A'), $this->entry('B', 5), $this->entry('C', 1)];

        self::assertSame([$c, $b], Ordering::placed([$a, $c, $b]));
        self::assertSame([1, 2, 3], [$a->position(), $c->position(), $b->position()]);
        self::assertSame('01JKP00000000000000000000A', $a->seasonId());
        self::assertSame([], Ordering::placed([$a, $c, $b]));

        $season = new Season('01JKP00000000000000000000A', self::S, 'Part', 2, new DateTimeImmutable('2026-12-03 UTC'));
        self::assertSame([$season], Ordering::placed([$season]));
        self::assertSame(1, $season->position());
    }

    public function testTheEntriesAreGroupedBySeason(): void
    {
        $one = new Season('01JKP00000000000000000000A', self::S, 'One', 1, new DateTimeImmutable('2026-12-03 UTC'));
        $two = new Season('01JKP00000000000000000000B', self::S, 'Two', 2, new DateTimeImmutable('2026-12-03 UTC'));
        $entries = [$this->entry('A', 1, $two->id()), $this->entry('B', 2, $one->id()), $this->entry('C', 3, $two->id()), $this->entry('D', 4, $one->id()), $this->entry('E', 5)];

        self::assertSame('B D A C', $this->titles(Ordering::bySeason($entries, [$one, $two])));
        self::assertSame('A C B D', $this->titles(Ordering::bySeason($entries, [$two, $one])));
    }
}
