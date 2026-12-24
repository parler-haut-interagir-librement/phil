<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\RoadmapBundle\Domain\Enum\Horizon;
use Phil\RoadmapBundle\Domain\Enum\ItemState;
use Phil\RoadmapBundle\Domain\Exception\ActionNotAllowed;
use Phil\RoadmapBundle\Domain\Exception\InvalidRoadmapItem;
use Phil\RoadmapBundle\Domain\Exception\RoadmapItemNotFound;
use Phil\RoadmapBundle\Domain\Model\IdeaLink;
use Phil\RoadmapBundle\Domain\Model\RoadmapItem;
use Phil\RoadmapBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RoadmapItem::class)]
#[CoversClass(IdeaLink::class)]
#[CoversClass(ActionNotAllowed::class)]
#[CoversClass(RoadmapItemNotFound::class)]
final class RoadmapItemTest extends TestCase
{
    use AssertsThrown;

    private const string ID = '01JKA00000000000000000000A';

    public function testANewItem(): void
    {
        $item = $this->item();

        self::assertSame(self::ID, $item->id());
        self::assertSame('product', $item->board());
        self::assertSame('Dark mode', $item->title());
        self::assertNull($item->summary());
        self::assertSame(Horizon::Next, $item->horizon());
        self::assertSame(ItemState::Open, $item->state());
        self::assertTrue($item->isOpen());
        self::assertSame(0, $item->supports());
        self::assertSame('ed', $item->createdBy());
        self::assertEquals($this->at('10:00'), $item->createdAt());
        self::assertEquals($this->at('10:00'), $item->updatedAt());
        self::assertNull($item->closedAt());
        self::assertNull($item->release());
        self::assertNull($item->releaseUrl());
        self::assertNull($item->reason());
    }

    public function testABlankSummaryIsNone(): void
    {
        $item = new RoadmapItem(self::ID, 'product', 'Dark mode', " \n ", Horizon::Now, 'ed', $this->at('10:00'));

        self::assertNull($item->summary());
        $item->revise('Dark mode', 'For the night.', $this->at('10:05'));
        self::assertSame('For the night.', $item->summary());
        self::assertEquals($this->at('10:05'), $item->updatedAt());
        $item->revise('Dark mode', null, $this->at('10:06'));
        self::assertNull($item->summary());
    }

    public function testTheValuesAreChecked(): void
    {
        foreach ([
            static fn (): RoadmapItem => new RoadmapItem('nope', 'product', 'Dark mode', null, Horizon::Now, 'ed', new DateTimeImmutable()),
            static fn (): RoadmapItem => new RoadmapItem(self::ID, 'a b', 'Dark mode', null, Horizon::Now, 'ed', new DateTimeImmutable()),
            static fn (): RoadmapItem => new RoadmapItem(self::ID, 'product', 'Da', null, Horizon::Now, 'ed', new DateTimeImmutable()),
            static fn (): RoadmapItem => new RoadmapItem(self::ID, 'product', 'Dark mode', "\x07", Horizon::Now, 'ed', new DateTimeImmutable()),
            static fn (): RoadmapItem => new RoadmapItem(self::ID, 'product', 'Dark mode', null, Horizon::Now, 'a@b', new DateTimeImmutable()),
        ] as $build) {
            self::assertThrown(InvalidRoadmapItem::class, null, $build);
        }
    }

    public function testAnItemMoves(): void
    {
        $item = $this->item();
        $item->moveTo(Horizon::Now, $this->at('10:05'));

        self::assertSame(Horizon::Now, $item->horizon());
        self::assertEquals($this->at('10:05'), $item->updatedAt());

        self::assertThrown(ActionNotAllowed::class, 'The item is already in the column "now".', fn () => $item->moveTo(Horizon::Now, $this->at('10:06')));
    }

    public function testAnItemShips(): void
    {
        $item = $this->item();
        $item->ship('2.4', null, $this->at('11:00'));

        self::assertSame(ItemState::Shipped, $item->state());
        self::assertFalse($item->isOpen());
        self::assertSame('2.4', $item->release());
        self::assertNull($item->releaseUrl());
        self::assertEquals($this->at('11:00'), $item->closedAt());
        self::assertEquals($this->at('11:00'), $item->updatedAt());
        self::assertSame(Horizon::Next, $item->horizon(), 'A closed item keeps the column it left.');
    }

    public function testAShippedItemDoesNotMoveShipOrDrop(): void
    {
        $item = $this->item();
        $item->ship('2.4', 'https://example.com/2.4', $this->at('11:00'));

        foreach ([
            'A shipped item is not moved.' => static fn () => $item->moveTo(Horizon::Now, new DateTimeImmutable()),
            'A shipped item is not shipped.' => static fn () => $item->ship('2.5', null, new DateTimeImmutable()),
            'A shipped item is not dropped.' => static fn () => $item->drop('No.', new DateTimeImmutable()),
        ] as $message => $refused) {
            try {
                $refused();
                self::fail($message);
            } catch (ActionNotAllowed $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }

        self::assertSame('2.4', $item->release());
    }

    public function testABadReleaseLeavesTheItemOpen(): void
    {
        $item = $this->item();

        try {
            $item->ship('2.4', 'http://example.com', $this->at('11:00'));
            self::fail('A release address in plain HTTP was accepted.');
        } catch (InvalidRoadmapItem) {
        }

        self::assertTrue($item->isOpen());
        self::assertNull($item->closedAt());
        self::assertNull($item->release());
    }

    public function testABadRevisionChangesNothing(): void
    {
        $item = $this->item();
        $before = clone $item;

        try {
            $item->revise('Another title', str_repeat('a', 5001), $this->at('11:00'));
            self::fail('A summary too long was accepted.');
        } catch (InvalidRoadmapItem) {
        }

        self::assertEquals($before, $item);
    }

    public function testAnItemIsDroppedAndReopened(): void
    {
        $item = $this->item();
        $item->drop("  Not now.\r\n  ", $this->at('11:00'));

        self::assertSame(ItemState::Dropped, $item->state());
        self::assertSame('Not now.', $item->reason());
        self::assertEquals($this->at('11:00'), $item->closedAt());

        $item->reopen(null, $this->at('12:00'));
        self::assertSame(ItemState::Open, $item->state());
        self::assertSame(Horizon::Next, $item->horizon());
        self::assertNull($item->reason());
        self::assertNull($item->closedAt());
        self::assertEquals($this->at('12:00'), $item->updatedAt());

        $item->ship('2.4', 'https://example.com/2.4', $this->at('13:00'));
        $item->reopen(Horizon::Later, $this->at('14:00'));
        self::assertSame(Horizon::Later, $item->horizon());
        self::assertNull($item->release());
        self::assertNull($item->releaseUrl());

        self::assertThrown(ActionNotAllowed::class, 'An open item is not reopened.', fn () => $item->reopen(null, $this->at('15:00')));
    }

    public function testADroppedItemIsNotDroppedAgain(): void
    {
        $item = $this->item();
        $item->drop('Not now.', $this->at('11:00'));

        self::assertThrown(ActionNotAllowed::class, 'A dropped item is not dropped.', fn () => $item->drop('Still not.', $this->at('11:01')));
    }

    public function testTheCount(): void
    {
        $item = $this->item();
        $item->countSupports(0);
        $item->countSupports(12);

        self::assertSame(12, $item->supports());

        self::assertThrown(InvalidRoadmapItem::class, 'A count of supports is 0 or more.', static fn () => $item->countSupports(-1));
    }

    public function testAnErasedMemberIsForgotten(): void
    {
        $item = $this->item();
        $link = new IdeaLink('01JKB00000000000000000000A', self::ID, 'ed', $this->at('10:01'));

        self::assertSame(0, $item->forget('bo', 'ghost'));
        self::assertSame(0, $link->forget('bo', 'ghost'));
        self::assertSame(1, $item->forget('ed', 'ghost'));
        self::assertSame(1, $link->forget('ed', 'ghost'));
        self::assertSame('ghost', $item->createdBy());
        self::assertSame('ghost', $link->linkedBy());
        self::assertSame('01JKB00000000000000000000A', $link->ideaId());
        self::assertSame(self::ID, $link->itemId());
        self::assertEquals($this->at('10:01'), $link->linkedAt());

        $this->expectException(InvalidRoadmapItem::class);
        $item->forget('ghost', 'a@b');
    }

    public function testALinkIsChecked(): void
    {
        $this->expectException(InvalidRoadmapItem::class);
        new IdeaLink('01JKB00000000000000000000A', self::ID, 'a@b', $this->at('10:01'));
    }

    public function testALinkForgetsToAValidStandIn(): void
    {
        $link = new IdeaLink('01JKB00000000000000000000A', self::ID, 'ed', $this->at('10:01'));

        $this->expectException(InvalidRoadmapItem::class);
        $link->forget('ed', '');
    }

    public function testTheItemNotFoundIsCut(): void
    {
        self::assertSame('No roadmap item "x'.str_repeat('é', 39).'".', RoadmapItemNotFound::of('x'.str_repeat('é', 40))->getMessage());
        self::assertSame('Refused.', ActionNotAllowed::because('Refused.')->getMessage());
    }

    private function item(): RoadmapItem
    {
        return new RoadmapItem(self::ID, 'product', 'Dark mode', null, Horizon::Next, 'ed', $this->at('10:00'));
    }

    private function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-04 '.$time.' UTC');
    }
}
