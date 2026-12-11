<?php

declare(strict_types=1);

namespace Phil\MindMap\Tests\Unit;

use Phil\JsonCanvas\Edge;
use Phil\JsonCanvas\EdgeEnd;
use Phil\JsonCanvas\JsonCanvas;
use Phil\JsonCanvas\Node\Node;
use Phil\JsonCanvas\Node\TextNode;
use Phil\JsonCanvas\Side;
use Phil\MindMap\Format\CanvasExport;
use Phil\MindMap\MindMap;
use Phil\MindMap\Topic;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Random\Engine;
use Random\Engine\Mt19937;
use Random\Randomizer;

#[CoversClass(CanvasExport::class)]
final class CanvasExportTest extends TestCase
{
    public function testEachTopicIsATextNodeInTheColumnOfItsLevel(): void
    {
        $canvas = CanvasExport::toCanvas(MindMapTest::plot()->withFolded('act1', true)->withText('act2', '# Act 2'));

        $boxes = [];
        foreach ($canvas->nodes as $node) {
            self::assertInstanceOf(TextNode::class, $node);
            $boxes[$node->id] = [$node->box->x, $node->box->y, $node->box->width, $node->box->height, $node->text];
        }

        self::assertSame([
            'plot' => [0, 80, 260, 60, 'The plot'],
            'act1' => [360, 40, 260, 60, 'Act 1'],
            'heist' => [720, 0, 260, 60, 'The heist'],
            'escape' => [720, 80, 260, 60, 'The escape'],
            'act2' => [360, 160, 260, 60, '\\# Act 2'],
        ], $boxes);
        self::assertSame([CanvasExport::FOLDED => true], $canvas->node('act1')?->extra);
        self::assertSame([], $canvas->node('plot')?->extra);
    }

    public function testEachChildIsJoinedToItsParentWithoutAnArrow(): void
    {
        $canvas = CanvasExport::toCanvas(MindMapTest::plot(), new Randomizer(new Mt19937(1)));

        self::assertSame(
            [['plot', 'act1'], ['act1', 'heist'], ['act1', 'escape'], ['plot', 'act2']],
            array_map(static fn (Edge $edge): array => [$edge->fromNode, $edge->toNode], $canvas->edges),
        );

        foreach ($canvas->edges as $edge) {
            self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/D', $edge->id);
            self::assertSame(Side::Right, $edge->fromSide);
            self::assertSame(Side::Left, $edge->toSide);
            self::assertSame(EdgeEnd::None, $edge->endShape());
            self::assertNull($edge->fromEnd);
        }

        self::assertSame(JsonCanvas::encode($canvas), JsonCanvas::encode(CanvasExport::toCanvas(MindMapTest::plot(), new Randomizer(new Mt19937(1)))));
    }

    public function testAnEdgeIdNeverTakesATopicId(): void
    {
        $taken = sodium_bin2hex(new Randomizer(new Mt19937(9))->getBytes(8));
        $map = new MindMap(new Topic('r', 'Root', [new Topic($taken, 'Child')]));

        $canvas = CanvasExport::toCanvas($map, new Randomizer(new Mt19937(9)));

        self::assertNotSame($taken, $canvas->edges[0]->id);
    }

    public function testEdgeIdsAreDistinct(): void
    {
        $engine = new class implements Engine {
            private int $calls = 0;

            public function generate(): string
            {
                // The same bytes twice, then others: the second edge must draw again.
                return pack('J', max(2, ++$this->calls));
            }
        };

        $canvas = CanvasExport::toCanvas(MindMapTest::plot(), new Randomizer($engine));

        self::assertSame(['0000000000000002', '0000000000000003', '0000000000000004', '0000000000000005'], array_map(static fn (Edge $edge): string => $edge->id, $canvas->edges));
    }

    public function testANodeIsAsTallAsItsTextAndSetsTheBandWhenTallerThanItsChildren(): void
    {
        // 123 characters, five lines of 28: 36 + 5 × 24 pixels, taller than its two children and the gap between.
        $long = new Topic('long', str_repeat('word ', 24).'end', [new Topic('a', 'A'), new Topic('b', 'B')]);
        $canvas = CanvasExport::toCanvas(new MindMap(new Topic('r', 'Root', [$long, new Topic('after', 'After')])));

        self::assertSame([0, 156], $this->top($canvas->node('long')));
        self::assertSame([8, 60], $this->top($canvas->node('a')));
        self::assertSame([88, 60], $this->top($canvas->node('b')));
        self::assertSame([176, 60], $this->top($canvas->node('after')));
        self::assertSame([88, 60], $this->top($canvas->node('r')));
    }

    public function testATextOfOneLineMoreMakesTheNodeTaller(): void
    {
        $canvas = CanvasExport::toCanvas(new MindMap(new Topic('r', str_repeat('a', 28), [new Topic('c', str_repeat('a', 29))])));

        self::assertSame(60, $canvas->node('r')?->box->height);
        self::assertSame(84, $canvas->node('c')?->box->height);
    }

    public function testCharactersAreCountedNotBytes(): void
    {
        self::assertSame(60, CanvasExport::toCanvas(new MindMap(new Topic('r', str_repeat('é', 28))))->node('r')?->box->height);
    }

    /**
     * @return array{int, int}
     */
    private function top(?Node $node): array
    {
        self::assertInstanceOf(Node::class, $node);

        return [$node->box->y, $node->box->height];
    }
}
