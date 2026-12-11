<?php

declare(strict_types=1);

namespace Phil\JsonCanvas\Tests\Unit;

use Phil\JsonCanvas\BackgroundStyle;
use Phil\JsonCanvas\Canvas;
use Phil\JsonCanvas\Edge;
use Phil\JsonCanvas\EdgeEnd;
use Phil\JsonCanvas\Exception\InvalidCanvas;
use Phil\JsonCanvas\Extensions;
use Phil\JsonCanvas\Fields;
use Phil\JsonCanvas\Node\FileNode;
use Phil\JsonCanvas\Node\GroupNode;
use Phil\JsonCanvas\Node\LinkNode;
use Phil\JsonCanvas\Node\Node;
use Phil\JsonCanvas\Node\TextNode;
use Phil\JsonCanvas\Node\UnknownNode;
use Phil\JsonCanvas\Rectangle;
use Phil\JsonCanvas\Side;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;
use stdClass;

#[CoversClass(Canvas::class)]
#[CoversClass(Fields::class)]
#[CoversClass(Extensions::class)]
#[CoversClass(Node::class)]
#[CoversClass(TextNode::class)]
#[CoversClass(FileNode::class)]
#[CoversClass(LinkNode::class)]
#[CoversClass(GroupNode::class)]
#[CoversClass(UnknownNode::class)]
#[CoversClass(Edge::class)]
#[CoversClass(InvalidCanvas::class)]
final class CanvasTest extends TestCase
{
    public function testEveryTypeOfNodeIsRead(): void
    {
        $canvas = Canvas::fromArray([
            'nodes' => [
                ['id' => 'g', 'type' => 'group', 'x' => 0, 'y' => 0, 'width' => 500, 'height' => 500, 'label' => 'Act 1', 'background' => 'bg.png', 'backgroundStyle' => 'cover'],
                ['id' => 't', 'type' => 'text', 'x' => 10, 'y' => 10, 'width' => 100, 'height' => 50, 'text' => 'Hello', 'color' => '#ff0000'],
                ['id' => 'f', 'type' => 'file', 'x' => 10.0, 'y' => 100, 'width' => 100, 'height' => 50, 'file' => 'a.md', 'subpath' => '#b'],
                ['id' => 'l', 'type' => 'link', 'x' => 10, 'y' => 200, 'width' => 100, 'height' => 50, 'url' => 'https://example.org'],
                ['id' => 's', 'type' => 'sticker', 'x' => 10, 'y' => 300, 'width' => 10, 'height' => 10, 'color' => '2', 'emoji' => '🎲'],
            ],
            'edges' => [
                ['id' => 'e', 'fromNode' => 't', 'toNode' => 'f', 'fromSide' => 'bottom', 'toSide' => 'top', 'fromEnd' => 'arrow', 'toEnd' => 'none', 'color' => '3', 'label' => 'then', 'app:w' => 1],
            ],
            'app:root' => 't',
        ]);

        [$group, $text, $file, $link, $sticker] = $canvas->nodes;
        self::assertInstanceOf(GroupNode::class, $group);
        self::assertSame(['Act 1', 'bg.png', BackgroundStyle::Cover], [$group->label, $group->background, $group->backgroundStyle]);
        self::assertInstanceOf(TextNode::class, $text);
        self::assertSame(['Hello', '#ff0000'], [$text->text, $text->color?->value]);
        self::assertInstanceOf(FileNode::class, $file);
        self::assertSame(['a.md', '#b', 10], [$file->file, $file->subpath, $file->box->x]);
        self::assertInstanceOf(LinkNode::class, $link);
        self::assertSame('https://example.org', $link->url);
        self::assertInstanceOf(UnknownNode::class, $sticker);
        self::assertSame(['sticker', '2', ['emoji' => '🎲']], [$sticker->type(), $sticker->color?->value, $sticker->extra]);

        $edge = $canvas->edges[0];
        self::assertSame([Side::Bottom, Side::Top, EdgeEnd::Arrow, EdgeEnd::None, '3', 'then', ['app:w' => 1]], [$edge->fromSide, $edge->toSide, $edge->fromEnd, $edge->toEnd, $edge->color?->value, $edge->label, $edge->extra]);
        self::assertSame(['app:root' => 't'], $canvas->extra);
    }

    public function testObjectsAreReadAsWellAsArrays(): void
    {
        $node = new stdClass();
        $node->id = 't';
        $node->type = 'text';
        $node->text = '';
        $node->x = 0;
        $node->y = 0;
        $node->width = 0;
        $node->height = 0;
        $node->{'app:empty'} = new stdClass();

        $document = new stdClass();
        $document->nodes = [$node];

        $canvas = Canvas::fromArray($document);

        self::assertEquals(['app:empty' => new stdClass()], $canvas->nodes[0]->extra);
        self::assertSame([], $canvas->edges);
    }

    public function testNullFieldsAreReadAsAbsent(): void
    {
        $canvas = Canvas::fromArray(['nodes' => [
            ['id' => 'g', 'type' => 'group', 'x' => 0, 'y' => 0, 'width' => 1, 'height' => 1, 'color' => null, 'label' => null, 'backgroundStyle' => null],
        ], 'edges' => null]);

        self::assertSame(['id' => 'g', 'type' => 'group', 'x' => 0, 'y' => 0, 'width' => 1, 'height' => 1], $canvas->nodes[0]->toArray());
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function invalidDocuments(): iterable
    {
        $text = ['id' => 't', 'type' => 'text', 'text' => 'x', 'x' => 0, 'y' => 0, 'width' => 1, 'height' => 1];

        yield 'not an object' => ['canvas', 'The canvas is invalid: an object is expected.'];
        yield 'a list' => [[1], 'The canvas is invalid: an object is expected.'];
        yield 'nodes not a list' => [['nodes' => ['a' => $text]], 'The canvas is invalid at nodes: an array is expected.'];
        yield 'nodes a string' => [['nodes' => 'x'], 'The canvas is invalid at nodes: an array is expected.'];
        yield 'edges not a list' => [['edges' => new stdClass()], 'The canvas is invalid at edges: an array is expected.'];
        yield 'a node not an object' => [['nodes' => [$text, 'x']], 'The canvas is invalid at nodes[1]: an object is expected.'];
        yield 'a node without an id' => [['nodes' => [array_diff_key($text, ['id' => 1])]], 'The canvas is invalid at nodes[0].id: the field is required.'];
        yield 'a node without a type' => [['nodes' => [array_diff_key($text, ['type' => 1])]], 'The canvas is invalid at nodes[0].type: the field is required.'];
        yield 'a node with a numeric id' => [['nodes' => [['id' => 5] + $text]], 'The canvas is invalid at nodes[0].id: a string is expected.'];
        yield 'a node with an empty id' => [['nodes' => [['id' => ''] + $text]], 'The canvas is invalid at nodes[0].id: an id is never empty.'];
        yield 'a node without x' => [['nodes' => [array_diff_key($text, ['x' => 1])]], 'The canvas is invalid at nodes[0].x: the field is required.'];
        yield 'a node with a string y' => [['nodes' => [['y' => '1'] + $text]], 'The canvas is invalid at nodes[0].y: an integer is expected.'];
        yield 'a node with a fractional width' => [['nodes' => [['width' => 1.5] + $text]], 'The canvas is invalid at nodes[0].width: an integer is expected.'];
        yield 'a node with a huge height' => [['nodes' => [['height' => 1e300] + $text]], 'The canvas is invalid at nodes[0].height: an integer is expected.'];
        yield 'a node beyond the integers of a float' => [['nodes' => [['x' => 9007199254740994.0] + $text]], 'The canvas is invalid at nodes[0].x: an integer is expected.'];
        yield 'a node with a negative fraction' => [['nodes' => [['y' => -0.5] + $text]], 'The canvas is invalid at nodes[0].y: an integer is expected.'];
        yield 'a node with an infinite x' => [['nodes' => [['x' => \INF] + $text]], 'The canvas is invalid at nodes[0].x: an integer is expected.'];
        yield 'a node with a negative height' => [['nodes' => [['height' => -1] + $text]], 'The canvas is invalid at nodes[0].height: a size is never negative.'];
        yield 'a node with a bad color' => [['nodes' => [['color' => 'red'] + $text]], 'The canvas is invalid at nodes[0].color: a preset from "1" to "6" or a hex color such as "#ff0000" is expected.'];
        yield 'a node with a numeric color' => [['nodes' => [['color' => 1] + $text]], 'The canvas is invalid at nodes[0].color: a string is expected.'];
        yield 'a text node without text' => [['nodes' => [array_diff_key($text, ['text' => 1])]], 'The canvas is invalid at nodes[0].text: the field is required.'];
        yield 'a file node with a bad subpath' => [['nodes' => [['type' => 'file', 'file' => 'a', 'subpath' => 'b'] + $text]], 'The canvas is invalid at nodes[0].subpath: a subpath starts with "#".'];
        yield 'a group with an unknown style' => [['nodes' => [['type' => 'group', 'backgroundStyle' => 'stretch'] + $text]], 'The canvas is invalid at nodes[0].backgroundStyle: "stretch" is not a known value.'];
        yield 'a node of an empty type' => [['nodes' => [['type' => ''] + $text]], 'The canvas is invalid at nodes[0].type: "" is not the type of an unknown node.'];
        yield 'an edge not an object' => [['nodes' => [$text], 'edges' => [[]]], 'The canvas is invalid at edges[0].id: the field is required.'];
        yield 'an edge without an end' => [['nodes' => [$text], 'edges' => [['id' => 'e', 'fromNode' => 't']]], 'The canvas is invalid at edges[0].toNode: the field is required.'];
        yield 'an edge with an empty end' => [['nodes' => [$text], 'edges' => [['id' => 'e', 'fromNode' => 't', 'toNode' => '']]], 'The canvas is invalid at edges[0].toNode: an id is never empty.'];
        yield 'an edge with an unknown side' => [['nodes' => [$text], 'edges' => [['id' => 'e', 'fromNode' => 't', 'toNode' => 't', 'toSide' => 'middle']]], 'The canvas is invalid at edges[0].toSide: "middle" is not a known value.'];
        yield 'an edge with an unknown end' => [['nodes' => [$text], 'edges' => [['id' => 'e', 'fromNode' => 't', 'toNode' => 't', 'fromEnd' => 'circle']]], 'The canvas is invalid at edges[0].fromEnd: "circle" is not a known value.'];
        yield 'an edge with a bad color' => [['nodes' => [$text], 'edges' => [['id' => 'e', 'fromNode' => 't', 'toNode' => 't', 'color' => '9']]], 'The canvas is invalid at edges[0].color: a preset from "1" to "6" or a hex color such as "#ff0000" is expected.'];
        yield 'an edge with a numeric label' => [['nodes' => [$text], 'edges' => [['id' => 'e', 'fromNode' => 't', 'toNode' => 't', 'label' => 3]]], 'The canvas is invalid at edges[0].label: a string is expected.'];
        yield 'an edge to a missing node' => [['nodes' => [$text], 'edges' => [['id' => 'e', 'fromNode' => 't', 'toNode' => 'x']]], 'The canvas is invalid at edges[0].toNode: no node has the id "x".'];
        yield 'an edge from a missing node' => [['nodes' => [$text], 'edges' => [['id' => 'e', 'fromNode' => 'x', 'toNode' => 't']]], 'The canvas is invalid at edges[0].fromNode: no node has the id "x".'];
        yield 'two nodes with one id' => [['nodes' => [$text, ['x' => 5] + $text]], 'The canvas is invalid at nodes[1].id: the id "t" is already taken by nodes[0].'];
        yield 'an edge with the id of a node' => [['nodes' => [$text], 'edges' => [['id' => 't', 'fromNode' => 't', 'toNode' => 't']]], 'The canvas is invalid at edges[0].id: the id "t" is already taken by nodes[0].'];
        yield 'two edges with one id' => [['nodes' => [$text], 'edges' => [['id' => 'e', 'fromNode' => 't', 'toNode' => 't'], ['id' => 'e', 'fromNode' => 't', 'toNode' => 't']]], 'The canvas is invalid at edges[1].id: the id "e" is already taken by edges[0].'];
    }

    #[DataProvider('invalidDocuments')]
    public function testADocumentThatBreaksTheFormatIsRefusedWithThePathOfTheField(mixed $document, string $message): void
    {
        $this->expectException(InvalidCanvas::class);
        $this->expectExceptionMessageIs($message);

        Canvas::fromArray($document);
    }

    public function testTheErrorOfTheEleventhNodeNamesIt(): void
    {
        $nodes = [];
        for ($index = 0; $index < 11; ++$index) {
            $nodes[] = ['id' => 'n'.$index, 'type' => 'file', 'file' => 'a', 'x' => 0, 'y' => 0, 'width' => 1, 'height' => 1];
        }
        $nodes[10]['subpath'] = 'b';

        try {
            Canvas::fromArray(['nodes' => $nodes]);
            self::fail('The subpath is refused.');
        } catch (InvalidCanvas $invalidCanvas) {
            self::assertSame('nodes[10].subpath', $invalidCanvas->path);
            self::assertSame('a subpath starts with "#"', $invalidCanvas->reason);
        }
    }

    public function testAnEdgeMayJoinANodeToItself(): void
    {
        $canvas = new Canvas([$this->text('a')], [new Edge('e', 'a', 'a')]);

        self::assertSame([$canvas->edges[0]], $canvas->edgesFrom('a'));
        self::assertSame([$canvas->edges[0]], $canvas->edgesTo('a'));
    }

    public function testItWritesNodesEdgesThenExtensions(): void
    {
        $canvas = new Canvas([$this->text('a')], [new Edge('e', 'a', 'a')], ['app:root' => 'a']);

        self::assertSame([
            'nodes' => [['id' => 'a', 'type' => 'text', 'text' => 'a', 'x' => 0, 'y' => 0, 'width' => 10, 'height' => 10]],
            'edges' => [['id' => 'e', 'fromNode' => 'a', 'toNode' => 'a']],
            'app:root' => 'a',
        ], $canvas->toArray());
    }

    public function testAnExtensionCannotTakeTheNameOfAField(): void
    {
        $this->expectException(InvalidCanvas::class);
        $this->expectExceptionMessageIs('The canvas is invalid at edges: a field of the format is not an extension.');

        new Canvas(extra: ['edges' => []]);
    }

    public function testItFindsNodesAndEdgesById(): void
    {
        $canvas = $this->chain();

        self::assertSame('b', $canvas->node('b')?->id);
        self::assertNull($canvas->node('ab'));
        self::assertSame('ab', $canvas->edge('ab')?->id);
        self::assertNull($canvas->edge('a'));
        self::assertSame(['ab', 'ac'], array_map(static fn (Edge $edge): string => $edge->id, $canvas->edgesFrom('a')));
        self::assertSame(['bc'], array_map(static fn (Edge $edge): string => $edge->id, $canvas->edgesFrom('b')));
        self::assertSame(['ac', 'bc'], array_map(static fn (Edge $edge): string => $edge->id, $canvas->edgesTo('c')));
        self::assertSame([], $canvas->edgesTo('a'));
    }

    public function testTheLastIntegerAFloatHoldsIsRead(): void
    {
        $canvas = Canvas::fromArray(['nodes' => [
            ['id' => 't', 'type' => 'text', 'text' => '', 'x' => 9007199254740992.0, 'y' => -9007199254740992.0, 'width' => 0.0, 'height' => 1],
        ]]);

        self::assertSame([9007199254740992, -9007199254740992, 0], [$canvas->nodes[0]->box->x, $canvas->nodes[0]->box->y, $canvas->nodes[0]->box->width]);
    }

    public function testAFreshIdSkipsTheIdsOfNodesAndEdges(): void
    {
        $drawn = new Randomizer(new Mt19937(2026));
        $first = sodium_bin2hex($drawn->getBytes(8));
        $second = sodium_bin2hex($drawn->getBytes(8));
        $third = sodium_bin2hex($drawn->getBytes(8));
        $canvas = new Canvas([self::text($first)], [new Edge($second, $first, $first)]);

        self::assertSame($third, $canvas->freshId(new Randomizer(new Mt19937(2026))));
    }

    public function testAFreshIdIsTakenByNothing(): void
    {
        $canvas = $this->chain();
        $id = $canvas->freshId();

        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/D', $id);
        self::assertNotSame($id, $canvas->freshId());
    }

    public function testAGroupHoldsTheNodesThatLieInsideIt(): void
    {
        $outer = new GroupNode('outer', new Rectangle(0, 0, 100, 100));
        $inner = new GroupNode('inner', new Rectangle(10, 10, 50, 50));
        $canvas = new Canvas([
            $this->text('before', new Rectangle(20, 20, 5, 5)),
            $outer,
            $inner,
            $this->text('across', new Rectangle(90, 90, 20, 20)),
            $this->text('outside', new Rectangle(200, 0, 5, 5)),
            $this->text('nested', new Rectangle(15, 15, 5, 5)),
        ]);

        self::assertSame(['before', 'inner', 'nested'], array_map(static fn (Node $node): string => $node->id, $canvas->nodesIn($outer)));
        self::assertSame(['before', 'nested'], array_map(static fn (Node $node): string => $node->id, $canvas->nodesIn($inner)));
    }

    public function testTheBoundsHoldEveryNode(): void
    {
        self::assertNull(new Canvas()->bounds());
        self::assertEquals(new Rectangle(0, 0, 10, 10), new Canvas([$this->text('a')])->bounds());
        self::assertEquals(
            new Rectangle(-5, 0, 215, 10),
            new Canvas([$this->text('a'), $this->text('b', new Rectangle(200, 2, 10, 2)), $this->text('c', new Rectangle(-5, 3, 1, 1))])->bounds(),
        );
    }

    public function testANodeAddedIsInFront(): void
    {
        $canvas = $this->chain()->withNode($this->text('d'));

        self::assertSame(['a', 'b', 'c', 'd'], $this->ids($canvas));
    }

    public function testANodeAddedNeedsAFreeId(): void
    {
        $this->expectException(InvalidCanvas::class);
        $this->expectExceptionMessageIs('The canvas is invalid at nodes[3].id: the id "b" is already taken by nodes[1].');

        $this->chain()->withNode($this->text('b'));
    }

    public function testANodeCannotTakeTheIdOfAnEdge(): void
    {
        $this->expectException(InvalidCanvas::class);
        $this->expectExceptionMessageIs('The canvas is invalid at edges[0].id: the id "ab" is already taken by nodes[3].');

        $this->chain()->withNode($this->text('ab'));
    }

    public function testANodeReplacedKeepsItsPlace(): void
    {
        $canvas = $this->chain()->replacingNode($this->text('b')->withText('B'));

        self::assertSame(['a', 'b', 'c'], $this->ids($canvas));
        self::assertInstanceOf(TextNode::class, $canvas->nodes[1]);
        self::assertSame('B', $canvas->nodes[1]->text);
        self::assertCount(3, $canvas->edges);
        self::assertSame(['app:root' => 'a'], $canvas->extra);
    }

    public function testOnlyANodeOfTheCanvasIsReplaced(): void
    {
        $this->expectException(InvalidCanvas::class);
        $this->expectExceptionMessageIs('The canvas is invalid at nodes: no node has the id "d".');

        $this->chain()->replacingNode($this->text('d'));
    }

    public function testANodeRemovedTakesItsEdgesWithIt(): void
    {
        $canvas = $this->chain()->withoutNode('b');

        self::assertSame(['a', 'c'], $this->ids($canvas));
        self::assertSame(['ac'], array_map(static fn (Edge $edge): string => $edge->id, $canvas->edges));
        self::assertSame(['app:root' => 'a'], $canvas->extra);
        self::assertEquals($this->chain(), $this->chain()->withoutNode('d'));
    }

    public function testEdgesAreAddedReplacedAndRemoved(): void
    {
        $canvas = $this->chain()
            ->withEdge(new Edge('ca', 'c', 'a'))
            ->replacingEdge(new Edge('ab', 'a', 'b', label: 'first'))
            ->withoutEdge('bc')
            ->withoutEdge('zz');

        self::assertSame(['ab', 'ac', 'ca'], array_map(static fn (Edge $edge): string => $edge->id, $canvas->edges));
        self::assertSame('first', $canvas->edges[0]->label);
        self::assertSame(['a', 'b', 'c'], $this->ids($canvas));
        self::assertSame(['app:root' => 'a'], $canvas->extra);
    }

    public function testAnEdgeAddedNeedsItsNodes(): void
    {
        $this->expectException(InvalidCanvas::class);
        $this->expectExceptionMessageIs('The canvas is invalid at edges[3].toNode: no node has the id "z".');

        $this->chain()->withEdge(new Edge('az', 'a', 'z'));
    }

    public function testOnlyAnEdgeOfTheCanvasIsReplaced(): void
    {
        $this->expectException(InvalidCanvas::class);
        $this->expectExceptionMessageIs('The canvas is invalid at edges: no edge has the id "zz".');

        $this->chain()->replacingEdge(new Edge('zz', 'a', 'b'));
    }

    public function testANodeMovesToTheFrontOrTheBack(): void
    {
        $canvas = $this->chain();

        self::assertSame(['b', 'c', 'a'], $this->ids($canvas->bringToFront('a')));
        self::assertSame(['c', 'a', 'b'], $this->ids($canvas->sendToBack('c')));
        self::assertSame($canvas, $canvas->bringToFront('z'));
        self::assertSame($canvas, $canvas->sendToBack('z'));
        self::assertCount(3, $canvas->bringToFront('a')->edges);
        self::assertCount(3, $canvas->sendToBack('c')->edges);
        self::assertSame(['app:root' => 'a'], $canvas->sendToBack('c')->extra);
        self::assertSame(['app:root' => 'a'], $canvas->bringToFront('a')->extra);
    }

    public function testItsExtensionsChange(): void
    {
        $canvas = $this->chain()->withExtra('app:zoom', 2)->withoutExtra('app:root')->withoutExtra('app:never');

        self::assertSame(['app:zoom' => 2], $canvas->extra);
        self::assertSame(['a', 'b', 'c'], $this->ids($canvas));
        self::assertCount(3, $canvas->edges);
    }

    public function testAnExtensionAddedByTheApplicationHasAPrefix(): void
    {
        $this->expectException(InvalidCanvas::class);
        $this->expectExceptionMessageIs('The canvas is invalid at zoom: an extension field is named with a prefix, such as "mind-map:folded".');

        new Canvas()->withExtra('zoom', 2);
    }

    private function text(string $id, ?Rectangle $box = null): TextNode
    {
        return new TextNode($id, $box ?? new Rectangle(0, 0, 10, 10), $id);
    }

    private function chain(): Canvas
    {
        return new Canvas(
            [$this->text('a'), $this->text('b'), $this->text('c')],
            [new Edge('ab', 'a', 'b'), new Edge('ac', 'a', 'c'), new Edge('bc', 'b', 'c')],
            ['app:root' => 'a'],
        );
    }

    /**
     * @return list<string>
     */
    private function ids(Canvas $canvas): array
    {
        return array_map(static fn (Node $node): string => $node->id, $canvas->nodes);
    }
}
