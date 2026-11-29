<?php

declare(strict_types=1);

namespace Phil\AnnouncementBar\Tests\Unit;

use DateTimeImmutable;
use Phil\AnnouncementBar\Announcement;
use Phil\AnnouncementBar\Audience;
use Phil\AnnouncementBar\Board;
use Phil\AnnouncementBar\Dismissals;
use Phil\AnnouncementBar\Exception\InvalidPlacement;
use Phil\AnnouncementBar\Level;
use Phil\AnnouncementBar\Visitor;
use Phil\AnnouncementBar\Visitors;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Board::class)]
#[CoversClass(InvalidPlacement::class)]
final class BoardTest extends TestCase
{
    public function testAnEmptyBoard(): void
    {
        $board = new Board();

        self::assertCount(0, $board);
        self::assertSame([], $board->all());
        self::assertNull($board->select(new Visitor('/'), new DateTimeImmutable('@0')));
        self::assertSame([], $board->shown(new Visitor('/'), new DateTimeImmutable('@0')));
        self::assertNull($board->nextChange(new DateTimeImmutable('@0')));
    }

    public function testPlacingBeforeAndAfter(): void
    {
        $board = new Board([$this->info('b'), $this->info('d')]);

        $board->add($this->info('a'), before: 'b');
        $board->add($this->info('c'), after: 'b');
        $board->add($this->info('e'), after: 'd');
        $board->add($this->info('f'));

        self::assertSame(['a', 'b', 'c', 'd', 'e', 'f'], $this->ids($board));
        self::assertCount(6, $board);
        self::assertTrue($board->has('c'));
        self::assertFalse($board->has('z'));
        self::assertSame('c', $board->get('c')->id);
    }

    public function testNumericIdentifiers(): void
    {
        $board = new Board([$this->info('1'), $this->info('3')]);
        $board->add($this->info('2'), before: '3');
        $board->add($this->info('4'), after: '3');
        $board->move('1', after: '4');

        self::assertSame(['2', '3', '4', '1'], $this->ids($board));
    }

    public function testMoving(): void
    {
        $board = new Board([$this->info('a'), $this->info('b'), $this->info('c'), $this->info('d')]);

        $board->move('d', before: 'a');
        self::assertSame(['d', 'a', 'b', 'c'], $this->ids($board));

        $board->move('d', after: 'b');
        self::assertSame(['a', 'b', 'd', 'c'], $this->ids($board));

        $board->move('a');
        self::assertSame(['b', 'd', 'c', 'a'], $this->ids($board));
    }

    public function testMovingAgainstItselfIsRefused(): void
    {
        $board = new Board([$this->info('a'), $this->info('b')]);

        foreach ([['a', null], [null, 'a']] as [$before, $after]) {
            try {
                $board->move('a', $before, $after);
                self::fail('Placing against itself is refused.');
            } catch (InvalidPlacement $exception) {
                self::assertSame('The announcement "a" cannot be placed against itself.', $exception->getMessage());
            }
        }

        self::assertSame(['a', 'b'], $this->ids($board));
    }

    public function testMovingAgainstAnUnknownAnnouncementKeepsTheBoard(): void
    {
        $board = new Board([$this->info('a'), $this->info('b')]);

        try {
            $board->move('a', after: 'z');
            self::fail('An unknown announcement is refused.');
        } catch (InvalidPlacement $invalidPlacement) {
            self::assertSame('The board holds no announcement "z".', $invalidPlacement->getMessage());
        }

        try {
            $board->move('a', before: 'b', after: 'b');
            self::fail('Both places are refused.');
        } catch (InvalidPlacement $invalidPlacement) {
            self::assertSame('An announcement is placed before another or after another, not both.', $invalidPlacement->getMessage());
        }

        self::assertSame(['a', 'b'], $this->ids($board));
    }

    public function testAddingIsChecked(): void
    {
        $board = new Board([$this->info('a')]);

        $refusals = [
            'The board already holds the announcement "a".' => fn () => $board->add($this->info('a')),
            'An announcement is placed before another or after another, not both.' => fn () => $board->add($this->info('b'), 'a', 'a'),
            'The board holds no announcement "z".' => fn () => $board->add($this->info('b'), before: 'z'),
            'The board holds no announcement "y".' => fn () => $board->add($this->info('b'), after: 'y'),
        ];

        foreach ($refusals as $message => $call) {
            try {
                $call();
                self::fail($message);
            } catch (InvalidPlacement $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }

        self::assertSame(['a'], $this->ids($board));
    }

    public function testTheBoardIsBounded(): void
    {
        $board = new Board(array_map(fn (int $i): Announcement => $this->info('a'.$i), range(1, Board::MAX_ANNOUNCEMENTS)));

        self::assertCount(Board::MAX_ANNOUNCEMENTS, $board);

        $this->expectExceptionObject(InvalidPlacement::because('A board holds at most 500 announcements.'));

        $board->add($this->info('more'));
    }

    public function testReplacingKeepsThePlace(): void
    {
        $board = new Board([$this->info('a'), $this->info('b'), $this->info('c')]);
        $edited = new Announcement('b', 'Edited');

        $board->replace($edited);

        self::assertSame(['a', 'b', 'c'], $this->ids($board));
        self::assertSame($edited, $board->get('b'));

        $this->expectExceptionObject(InvalidPlacement::because('The board holds no announcement "z".'));

        $board->replace($this->info('z'));
    }

    public function testRemoving(): void
    {
        $board = new Board([$this->info('a'), $this->info('b')]);
        $board->remove('a');

        self::assertSame(['b'], $this->ids($board));

        $this->expectExceptionObject(InvalidPlacement::because('The board holds no announcement "a".'));

        $board->remove('a');
    }

    public function testTheMostPressingLevelIsSelectedThenTheBoardsOrder(): void
    {
        $now = new DateTimeImmutable('@0');
        $visitor = new Visitor('/');
        $board = new Board([
            $this->info('news'),
            new Announcement('delay', 'Delay', Level::Warning),
            new Announcement('maintenance', 'Maintenance', Level::Warning),
            new Announcement('outage', 'Outage', Level::Urgent),
            new Announcement('fire', 'Fire drill', Level::Urgent),
        ]);

        self::assertSame('outage', $board->select($visitor, $now)?->id);
        self::assertSame(['outage', 'fire', 'delay', 'maintenance', 'news'], array_map(static fn (Announcement $a): string => $a->id, $board->shown($visitor, $now)));

        $board->remove('outage');
        self::assertSame('fire', $board->select($visitor, $now)?->id);

        $board->remove('fire');
        self::assertSame('delay', $board->select($visitor, $now)?->id);

        $board->move('maintenance', before: 'delay');
        self::assertSame('maintenance', $board->select($visitor, $now)?->id);

        $board->remove('maintenance');
        $board->remove('delay');
        self::assertSame('news', $board->select($visitor, $now)?->id);
    }

    public function testAnUrgentAnnouncementAfterLesserOnesIsSelected(): void
    {
        $board = new Board([
            $this->info('news'),
            new Announcement('delay', 'Delay', Level::Warning),
            new Announcement('later', 'Later news'),
            new Announcement('outage', 'Outage', Level::Urgent),
            new Announcement('second', 'Second outage', Level::Urgent),
        ]);

        self::assertSame('outage', $board->select(new Visitor('/'), new DateTimeImmutable('@0'))?->id);
    }

    public function testOnlyWhatTheVisitorMaySeeIsSelected(): void
    {
        $now = new DateTimeImmutable('@1000');
        $closed = new Announcement('closed', 'Closed', Level::Urgent);
        $board = new Board([
            new Announcement('members', 'Members', Level::Urgent, audience: new Audience(Visitors::SignedIn)),
            new Announcement('future', 'Future', Level::Urgent, startsAt: new DateTimeImmutable('@2000')),
            new Announcement('past', 'Past', Level::Warning, endsAt: new DateTimeImmutable('@1000')),
            $closed,
            new Announcement('market', 'Market', Level::Warning, audience: new Audience(paths: ['/market'])),
            $this->info('news'),
        ]);
        $visitor = new Visitor('/', dismissals: Dismissals::none()->with($closed));

        self::assertSame('news', $board->select($visitor, $now)?->id);
        self::assertSame(['news'], array_map(static fn (Announcement $a): string => $a->id, $board->shown($visitor, $now)));
        self::assertSame('market', $board->select(new Visitor('/market', dismissals: $visitor->dismissals), $now)?->id);
        self::assertSame('members', $board->select(new Visitor('/', true), $now)?->id);
        self::assertNull(new Board([$closed])->select($visitor, $now));
    }

    public function testShownKeepsTheBoardsOrderWithinALevel(): void
    {
        $now = new DateTimeImmutable('@0');
        $board = new Board([
            $this->info('i1'),
            new Announcement('w1', 'W', Level::Warning),
            $this->info('i2'),
            new Announcement('u1', 'U', Level::Urgent),
            $this->info('i3'),
            new Announcement('w2', 'W', Level::Warning),
            new Announcement('u2', 'U', Level::Urgent),
            $this->info('i4'),
        ]);

        self::assertSame(['u1', 'u2', 'w1', 'w2', 'i1', 'i2', 'i3', 'i4'], array_map(static fn (Announcement $a): string => $a->id, $board->shown(new Visitor('/'), $now)));
    }

    public function testTheNextChange(): void
    {
        $board = new Board([
            $this->info('always'),
            new Announcement('a', 'A', startsAt: new DateTimeImmutable('@300'), endsAt: new DateTimeImmutable('@900')),
            new Announcement('b', 'B', startsAt: new DateTimeImmutable('@100'), endsAt: new DateTimeImmutable('@500')),
            new Announcement('c', 'C', endsAt: new DateTimeImmutable('@700')),
        ]);

        self::assertEquals(new DateTimeImmutable('@100'), $board->nextChange(new DateTimeImmutable('@0')));
        self::assertEquals(new DateTimeImmutable('@300'), $board->nextChange(new DateTimeImmutable('@100')));
        self::assertEquals(new DateTimeImmutable('@500'), $board->nextChange(new DateTimeImmutable('@300')));
        self::assertEquals(new DateTimeImmutable('@700'), $board->nextChange(new DateTimeImmutable('@500')));
        self::assertEquals(new DateTimeImmutable('@900'), $board->nextChange(new DateTimeImmutable('@899')));
        self::assertNull($board->nextChange(new DateTimeImmutable('@900')));
    }

    public function testTheNextChangeIsTheEarliestWhateverTheOrder(): void
    {
        $board = new Board([
            new Announcement('late', 'Late', startsAt: new DateTimeImmutable('@800')),
            new Announcement('early', 'Early', startsAt: new DateTimeImmutable('@200')),
            new Announcement('middle', 'Middle', startsAt: new DateTimeImmutable('@500')),
        ]);

        self::assertEquals(new DateTimeImmutable('@200'), $board->nextChange(new DateTimeImmutable('@0')));
    }

    private function info(string $id): Announcement
    {
        return new Announcement($id, 'Announcement '.$id);
    }

    /**
     * @return list<string>
     */
    private function ids(Board $board): array
    {
        return array_map(static fn (Announcement $a): string => $a->id, $board->all());
    }
}
