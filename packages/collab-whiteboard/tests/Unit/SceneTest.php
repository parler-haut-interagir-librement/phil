<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Tests\Unit;

use Phil\CollabWhiteboard\Exception\InvalidWhiteboard;
use Phil\CollabWhiteboard\Scene;
use Phil\CollabWhiteboard\Stroke;
use Phil\CollabWhiteboard\Tests\Support\Boards;
use Phil\JsonCanvas\Canvas;
use Phil\JsonCanvas\Edge;
use Phil\JsonCanvas\Node\Node;
use Phil\JsonCanvas\Rectangle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

#[CoversClass(Scene::class)]
#[CoversClass(InvalidWhiteboard::class)]
final class SceneTest extends TestCase
{
    public function testAStrokeIdIsUniqueAmongStrokes(): void
    {
        $this->expectExceptionObject(InvalidWhiteboard::because('The id "s" is already taken.'));

        new Scene(strokes: [Boards::stroke('s'), Boards::stroke('s')]);
    }

    public function testAStrokeIdIsUniqueAmongNodes(): void
    {
        $this->expectExceptionObject(InvalidWhiteboard::because('The id "a" is already taken.'));

        new Scene(new Canvas([Boards::text('a')]), [Boards::stroke('a')]);
    }

    public function testAStrokeIdIsUniqueAmongEdges(): void
    {
        $this->expectExceptionObject(InvalidWhiteboard::because('The id "e" is already taken.'));

        new Scene(Boards::scene()->canvas, [Boards::stroke('e')]);
    }

    public function testTheInkTravelsInItsOwnFieldOfTheCanvas(): void
    {
        $scene = Boards::scene();
        $canvas = $scene->toCanvas();

        self::assertSame([Boards::stroke('s1')->toArray(), Boards::stroke('s2', [[50, 50], [60, 70]])->toArray()], $canvas->extra[Scene::STROKES_FIELD]);
        self::assertEquals($scene, Scene::fromCanvas($canvas));
        self::assertSame([], Scene::fromCanvas($canvas)->canvas->extra);
    }

    public function testACanvasWithoutInkStaysAsItWas(): void
    {
        $canvas = new Canvas([Boards::text('a')], extra: ['other:field' => 1]);
        $scene = Scene::fromCanvas($canvas);

        self::assertSame([], $scene->strokes);
        self::assertEquals($canvas, $scene->toCanvas());
    }

    public function testTheInkFieldIsAList(): void
    {
        $this->expectExceptionObject(InvalidWhiteboard::because('The field "collab-whiteboard:strokes" is a list of strokes.'));

        Scene::fromCanvas(new Canvas(extra: [Scene::STROKES_FIELD => ['a' => []]]));
    }

    public function testTheInkFieldIsNotAScalar(): void
    {
        $this->expectException(InvalidWhiteboard::class);

        Scene::fromCanvas(new Canvas(extra: [Scene::STROKES_FIELD => 'ink']));
    }

    public function testItFindsAnElement(): void
    {
        $scene = Boards::scene();

        self::assertSame('s2', $scene->stroke('s2')?->id);
        self::assertNull($scene->stroke('a'));

        foreach (['a', 'e', 's1'] as $id) {
            self::assertTrue($scene->has($id), $id);
        }
        self::assertFalse($scene->has('z'));
    }

    public function testAFreshIdIsTakenByNothing(): void
    {
        $seeded = new Randomizer(new Mt19937(7));
        $taken = new Randomizer(new Mt19937(7))->getBytes(8);
        $scene = new Scene(strokes: [Boards::stroke(sodium_bin2hex($taken))]);

        $id = $scene->freshId($seeded);

        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $id);
        self::assertNotSame(sodium_bin2hex($taken), $id);
        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $scene->freshId());
    }

    public function testItCountsElementsAndPoints(): void
    {
        $scene = Boards::scene();

        self::assertSame(5, $scene->elementCount());
        self::assertSame(4, $scene->pointCount());
        self::assertSame(0, new Scene()->pointCount());
    }

    public function testTheBoundsHoldCardsAndInk(): void
    {
        self::assertEquals(new Rectangle(0, 0, 300, 70), Boards::scene()->bounds());
        self::assertEquals(new Rectangle(-5, 0, 15, 10), new Scene(strokes: [Boards::stroke('s', [[-5, 0], [10, 10]])])->bounds());
        self::assertEquals(new Rectangle(0, 0, 100, 50), new Scene(new Canvas([Boards::text('a')]))->bounds());
        self::assertNull(new Scene()->bounds());
    }

    public function testAStrokeIsAddedInFront(): void
    {
        $scene = Boards::scene()->withStroke(Boards::stroke('s3'));

        self::assertSame(['s1', 's2', 's3'], $this->strokeIds($scene));
    }

    public function testACanvasIsCheckedAgainstTheInk(): void
    {
        $this->expectException(InvalidWhiteboard::class);

        Boards::scene()->withCanvas(new Canvas([Boards::text('s1')]));
    }

    public function testErasingRemovesNodesTheirEdgesAndStrokes(): void
    {
        $scene = Boards::scene()->without('a', 's2', 'unknown');

        self::assertSame(['b'], array_map(static fn (Node $node): string => $node->id, $scene->canvas->nodes));
        self::assertSame([], $scene->canvas->edges);
        self::assertSame(['s1'], $this->strokeIds($scene));
    }

    public function testErasingLeavesListsAndTheEdgesBetweenKeptCards(): void
    {
        $scene = Boards::scene()->withCanvas(Boards::scene()->canvas->withNode(Boards::text('c', 400))->withEdge(new Edge('f', 'b', 'c')))->without('a', 's1');

        self::assertSame(['b', 'c'], array_map(static fn (Node $node): string => $node->id, $scene->canvas->nodes));
        self::assertSame([0, 1], array_keys($scene->canvas->nodes));
        self::assertSame(['f'], array_map(static fn (Edge $edge): string => $edge->id, $scene->canvas->edges));
        self::assertSame([0], array_keys($scene->canvas->edges));
        self::assertSame(['s2'], $this->strokeIds($scene));
        self::assertSame([0], array_keys($scene->strokes));
        self::assertCount(1, Boards::scene()->without('s1')->canvas->edges);
    }

    public function testErasingAnEdgeOrAnEndRemovesTheEdge(): void
    {
        self::assertSame([], Boards::scene()->without('e')->canvas->edges);
        self::assertSame([], Boards::scene()->without('b')->canvas->edges);
        self::assertCount(2, Boards::scene()->without('e')->canvas->nodes);
    }

    public function testErasingKeepsTheFieldsOfOtherApplications(): void
    {
        $scene = new Scene(new Canvas([Boards::text('a')], extra: ['other:field' => 1]));

        self::assertSame(['other:field' => 1], $scene->without('a')->canvas->extra);
        self::assertSame(['other:field' => 1], $scene->movedBy(1, 1, 'a')->canvas->extra);
    }

    public function testAMoveShiftsTheNamedNodesAndStrokes(): void
    {
        $scene = Boards::scene()->movedBy(5, -5, 'a', 's2', 'unknown');

        self::assertEquals(new Rectangle(5, -5, 100, 50), $scene->canvas->node('a')?->box);
        self::assertEquals(new Rectangle(200, 0, 100, 50), $scene->canvas->node('b')?->box);
        self::assertSame([[0, 0], [10, 10]], $scene->stroke('s1')?->toArray()['points']);
        self::assertSame([[55, 45], [65, 65]], $scene->stroke('s2')?->toArray()['points']);
        self::assertCount(1, $scene->canvas->edges);
    }

    public function testAStrokeIsRestackedWithinTheInk(): void
    {
        $scene = Boards::scene()->withStroke(Boards::stroke('s3'));

        self::assertSame(['s2', 's3', 's1'], $this->strokeIds($scene->broughtToFront('s1')));
        self::assertSame(['s3', 's1', 's2'], $this->strokeIds($scene->sentToBack('s3')));
        self::assertSame([0, 1, 2], array_keys($scene->sentToBack('s3')->strokes));
        self::assertSame([0, 1, 2], array_keys($scene->broughtToFront('s1')->strokes));
        self::assertSame(['s1', 's2', 's3'], $this->strokeIds($scene->broughtToFront('a')));
    }

    public function testANodeIsRestackedWithinTheCards(): void
    {
        $scene = Boards::scene();

        self::assertSame(['b', 'a'], array_map(static fn (Node $node): string => $node->id, $scene->broughtToFront('a')->canvas->nodes));
        self::assertSame(['b', 'a'], array_map(static fn (Node $node): string => $node->id, $scene->sentToBack('b')->canvas->nodes));
        self::assertSame(['s1', 's2'], $this->strokeIds($scene->sentToBack('b')));
        self::assertEquals($scene, $scene->sentToBack('unknown'));
        self::assertEquals($scene, $scene->broughtToFront('unknown'));
    }

    public function testClearingEmptiesTheBoardButKeepsOtherFields(): void
    {
        $scene = new Scene(new Canvas([Boards::text('a')], [], ['other:field' => true]), [Boards::stroke('s')])->cleared();

        self::assertSame([], $scene->canvas->nodes);
        self::assertSame([], $scene->strokes);
        self::assertSame(['other:field' => true], $scene->canvas->extra);
    }

    public function testAnEdgeCanBeAddedThroughTheCanvas(): void
    {
        $scene = Boards::scene();
        $scene = $scene->withCanvas($scene->canvas->withEdge(new Edge('f', 'b', 'a')));

        self::assertCount(2, $scene->canvas->edges);
        self::assertSame(['s1', 's2'], $this->strokeIds($scene));
    }

    /**
     * @return list<string>
     */
    private function strokeIds(Scene $scene): array
    {
        return array_map(static fn (Stroke $stroke): string => $stroke->id, $scene->strokes);
    }
}
