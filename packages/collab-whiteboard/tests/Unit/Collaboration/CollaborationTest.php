<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Tests\Unit\Collaboration;

use Phil\CollabWhiteboard\Collaboration\Change;
use Phil\CollabWhiteboard\Collaboration\Collaboration;
use Phil\CollabWhiteboard\Collaboration\FollowMode;
use Phil\CollabWhiteboard\Collaboration\InMemoryWhiteboardStore;
use Phil\CollabWhiteboard\Collaboration\LaserPointer;
use Phil\CollabWhiteboard\Collaboration\Participant;
use Phil\CollabWhiteboard\Collaboration\PresenterView;
use Phil\CollabWhiteboard\Collaboration\Role;
use Phil\CollabWhiteboard\Collaboration\Viewport;
use Phil\CollabWhiteboard\Collaboration\Whiteboard;
use Phil\CollabWhiteboard\Exception\AccessDenied;
use Phil\CollabWhiteboard\Exception\InvalidWhiteboard;
use Phil\CollabWhiteboard\Exception\WhiteboardBusy;
use Phil\CollabWhiteboard\Limits;
use Phil\CollabWhiteboard\Operation\Clear;
use Phil\CollabWhiteboard\Operation\DrawStroke;
use Phil\CollabWhiteboard\Operation\Erase;
use Phil\CollabWhiteboard\Point;
use Phil\CollabWhiteboard\Scene;
use Phil\CollabWhiteboard\Stroke;
use Phil\CollabWhiteboard\Tests\Support\Boards;
use Phil\CollabWhiteboard\Tests\Support\ContestedStore;
use Phil\CollabWhiteboard\Tests\Support\RecordedUpdates;
use Phil\JsonCanvas\Rectangle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Collaboration::class)]
#[CoversClass(Whiteboard::class)]
#[CoversClass(InMemoryWhiteboardStore::class)]
#[CoversClass(Change::class)]
#[CoversClass(LaserPointer::class)]
#[CoversClass(PresenterView::class)]
#[CoversClass(Viewport::class)]
#[CoversClass(Participant::class)]
#[CoversClass(Role::class)]
#[CoversClass(FollowMode::class)]
#[CoversClass(AccessDenied::class)]
#[CoversClass(WhiteboardBusy::class)]
#[CoversClass(InvalidWhiteboard::class)]
final class CollaborationTest extends TestCase
{
    private InMemoryWhiteboardStore $store;

    private RecordedUpdates $updates;

    private Collaboration $collaboration;

    protected function setUp(): void
    {
        $this->store = new InMemoryWhiteboardStore();
        $this->updates = new RecordedUpdates();
        $this->collaboration = new Collaboration($this->store, $this->updates);
    }

    public function testANewBoardIsEmptyAndSavedWithItsFirstChange(): void
    {
        self::assertEquals(new Whiteboard('board'), $this->collaboration->open('board'));
        self::assertNull($this->store->find('board'));

        $change = $this->collaboration->apply('board', $this->editor(), new DrawStroke(Boards::stroke('s')));

        self::assertEquals(new Change('board', 1, 'ana', new DrawStroke(Boards::stroke('s'))), $change);
        self::assertSame(1, $this->store->find('board')?->version);
        self::assertSame($this->store->find('board'), $this->collaboration->open('board'));
        self::assertSame([$change], $this->updates->sent);
    }

    public function testEveryChangeRaisesTheVersionByOne(): void
    {
        $this->collaboration->apply('board', $this->editor(), new DrawStroke(Boards::stroke('s1')));
        $change = $this->collaboration->apply('board', $this->editor(), new DrawStroke(Boards::stroke('s2')));

        self::assertSame(2, $change->version);
        self::assertSame(['type' => 'change', 'version' => 2, 'by' => 'ana', 'operation' => new DrawStroke(Boards::stroke('s2'))->toArray()], $change->toArray());
        self::assertCount(2, $this->collaboration->open('board')->scene->strokes);
    }

    public function testAViewerChangesNothing(): void
    {
        try {
            $this->collaboration->apply('board', new Participant('vic', Role::Viewer), new Erase(['s']));
            self::fail('A viewer erased.');
        } catch (AccessDenied $accessDenied) {
            self::assertSame('The participant "vic" is viewer; this needs editor.', $accessDenied->getMessage());
        }

        self::assertSame([], $this->updates->sent);
        self::assertNull($this->store->find('board'));
    }

    public function testOnlyAFacilitatorClears(): void
    {
        $this->collaboration->apply('board', $this->editor(), new DrawStroke(Boards::stroke('s')));

        try {
            $this->collaboration->apply('board', $this->editor(), new Clear());
            self::fail('An editor cleared the board.');
        } catch (AccessDenied $accessDenied) {
            self::assertSame('The participant "ana" is editor; this needs facilitator.', $accessDenied->getMessage());
        }

        $this->collaboration->apply('board', $this->facilitator(), new Clear());

        self::assertSame(0, $this->collaboration->open('board')->scene->elementCount());
    }

    public function testAChangePastTheLimitsLeavesTheBoardAsItWas(): void
    {
        $collaboration = new Collaboration($this->store, $this->updates, new Limits(maxElements: 1));
        $collaboration->apply('board', $this->editor(), new DrawStroke(Boards::stroke('s1')));

        try {
            $collaboration->apply('board', $this->editor(), new DrawStroke(Boards::stroke('s2')));
            self::fail('A board went past its limit.');
        } catch (InvalidWhiteboard $invalidWhiteboard) {
            self::assertSame('A board holds at most 1 elements.', $invalidWhiteboard->getMessage());
        }

        self::assertSame(1, $this->store->find('board')?->version);
        self::assertCount(1, $this->updates->sent);
    }

    public function testAChangeIsAppliedAgainWhenAnotherWasSavedInBetween(): void
    {
        $store = new ContestedStore(4);
        $collaboration = new Collaboration($store, $this->updates);

        $change = $collaboration->apply('board', $this->editor(), new DrawStroke(Boards::stroke('mine')));

        self::assertSame(5, $store->saves);
        self::assertSame(5, $change->version);
        self::assertSame(['other-1', 'other-2', 'other-3', 'other-4', 'mine'], array_map(static fn (Stroke $stroke): string => $stroke->id, $store->find('board')->scene->strokes ?? []));
        self::assertSame([$change], $this->updates->sent);
    }

    public function testABoardThatKeepsChangingIsReportedBusy(): void
    {
        $store = new ContestedStore(5);
        $collaboration = new Collaboration($store, $this->updates);

        try {
            $collaboration->apply('board', $this->editor(), new DrawStroke(Boards::stroke('mine')));
            self::fail('A change was saved under constant contention.');
        } catch (WhiteboardBusy $whiteboardBusy) {
            self::assertSame('The board "board" changed under each of 5 attempts to save an operation.', $whiteboardBusy->getMessage());
        }

        self::assertSame(5, $store->saves);
        self::assertSame([], $this->updates->sent);
    }

    public function testAnEditorPointsWithTheLaserWithoutChangingTheBoard(): void
    {
        $this->collaboration->point('board', $this->editor(), new Point(10, -20));

        self::assertEquals([new LaserPointer('board', 'ana', new Point(10, -20))], $this->updates->sent);
        self::assertSame(['type' => 'laser', 'by' => 'ana', 'x' => 10, 'y' => -20], $this->updates->sent[0]->toArray());
        self::assertNull($this->store->find('board'));
    }

    public function testAViewerHasNoLaser(): void
    {
        $this->expectException(AccessDenied::class);

        $this->collaboration->point('board', new Participant('vic', Role::Viewer), new Point(0, 0));
    }

    public function testTheLaserStaysOnTheBoard(): void
    {
        $collaboration = new Collaboration($this->store, $this->updates, new Limits(maxCoordinate: 10));
        $collaboration->point('board', $this->facilitator(), new Point(10, -10));

        foreach ([new Point(11, 0), new Point(0, -11)] as $point) {
            try {
                $collaboration->point('board', $this->facilitator(), $point);
                self::fail('The laser left the board.');
            } catch (InvalidWhiteboard) {
            }
        }

        self::assertCount(1, $this->updates->sent);
    }

    public function testAFacilitatorLeadsTheView(): void
    {
        $viewport = new Viewport(new Rectangle(-10, 20, 800, 600));
        $this->collaboration->present('board', $this->facilitator(), $viewport, FollowMode::Continuous);

        self::assertEquals([new PresenterView('board', 'fay', $viewport, FollowMode::Continuous)], $this->updates->sent);
        self::assertSame(['type' => 'view', 'by' => 'fay', 'follow' => 'continuous', 'x' => -10, 'y' => 20, 'width' => 800, 'height' => 600], $this->updates->sent[0]->toArray());
    }

    public function testAnEditorLeadsNoView(): void
    {
        $this->expectException(AccessDenied::class);

        $this->collaboration->present('board', $this->editor(), new Viewport(new Rectangle(0, 0, 1, 1)), FollowMode::Once);
    }

    public function testThePresentedViewStaysOnTheBoard(): void
    {
        $collaboration = new Collaboration($this->store, $this->updates, new Limits(maxCoordinate: 10));
        $collaboration->present('board', $this->facilitator(), new Viewport(new Rectangle(-10, 10, 10, 10)), FollowMode::Stop);

        foreach ([new Rectangle(-11, 0, 1, 1), new Rectangle(0, 11, 1, 1), new Rectangle(0, 0, 11, 1), new Rectangle(0, 0, 1, 11)] as $area) {
            try {
                $collaboration->present('board', $this->facilitator(), new Viewport($area), FollowMode::Once);
                self::fail('The view left the board.');
            } catch (InvalidWhiteboard) {
            }
        }

        self::assertCount(1, $this->updates->sent);
    }

    public function testAViewShowsAnArea(): void
    {
        foreach ([new Rectangle(0, 0, 0, 1), new Rectangle(0, 0, 1, 0)] as $area) {
            try {
                new Viewport($area);
                self::fail('An empty view was made.');
            } catch (InvalidWhiteboard $invalidWhiteboard) {
                self::assertSame('A view shows an area that is not empty.', $invalidWhiteboard->getMessage());
            }
        }

        self::assertSame(1, new Viewport(new Rectangle(0, 0, 1, 1))->area->width);
    }

    public function testEachRoleAllowsWhatTheOnesBeforeItAllow(): void
    {
        self::assertTrue(Role::Viewer->allows(Role::Viewer));
        self::assertFalse(Role::Viewer->allows(Role::Editor));
        self::assertTrue(Role::Editor->allows(Role::Viewer));
        self::assertTrue(Role::Editor->allows(Role::Editor));
        self::assertFalse(Role::Editor->allows(Role::Facilitator));
        self::assertTrue(Role::Facilitator->allows(Role::Viewer));
        self::assertTrue(Role::Facilitator->allows(Role::Facilitator));
    }

    public function testAParticipantIdHas1To128Bytes(): void
    {
        self::assertSame(str_repeat('a', 128), new Participant(str_repeat('a', 128), Role::Viewer)->id);

        foreach (['', str_repeat('a', 129)] as $id) {
            try {
                new Participant($id, Role::Viewer);
                self::fail('A participant got an id of '.\strlen($id).' bytes.');
            } catch (InvalidWhiteboard $invalidWhiteboard) {
                self::assertSame('The id of a participant has 1 to 128 bytes.', $invalidWhiteboard->getMessage());
            }
        }
    }

    public function testABoardHasAnIdAndAVersionNeverNegative(): void
    {
        self::assertSame(0, new Whiteboard('b')->version);
        self::assertEquals(new Scene(), new Whiteboard('b')->scene);

        try {
            new Whiteboard('');
            self::fail('A board without an id was made.');
        } catch (InvalidWhiteboard $invalidWhiteboard) {
            self::assertSame('A board has an id.', $invalidWhiteboard->getMessage());
        }

        $this->expectExceptionObject(InvalidWhiteboard::because('The version of a board is never negative.'));

        new Whiteboard('b', version: -1);
    }

    public function testTheStoreKeepsOnlyTheNextVersion(): void
    {
        self::assertFalse($this->store->save(new Whiteboard('b')));
        self::assertFalse($this->store->save(new Whiteboard('b', version: 2)));
        self::assertTrue($this->store->save(new Whiteboard('b', version: 1)));
        self::assertFalse($this->store->save(new Whiteboard('b', version: 1)));
        self::assertTrue($this->store->save(new Whiteboard('b', version: 2)));
        self::assertTrue($this->store->save(new Whiteboard('c', version: 1)));
        self::assertSame(2, $this->store->find('b')?->version);
    }

    private function editor(): Participant
    {
        return new Participant('ana', Role::Editor);
    }

    private function facilitator(): Participant
    {
        return new Participant('fay', Role::Facilitator);
    }
}
