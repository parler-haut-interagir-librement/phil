<?php

declare(strict_types=1);

namespace Phil\StoryGraph\Tests\Unit;

use Phil\StoryGraph\Canvas\CanvasExporter;
use Phil\StoryGraph\Choice;
use Phil\StoryGraph\Node;
use Phil\StoryGraph\NodeKind;
use Phil\StoryGraph\Story;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CanvasExporter::class)]
final class CanvasExporterTest extends TestCase
{
    public function testTheLessonIsLaidOutByDistanceFromTheStart(): void
    {
        $canvas = new CanvasExporter()->toArray(Lesson::story());

        self::assertSame([
            ['id' => 'n1', 'type' => 'text', 'x' => 0, 'y' => 0, 'width' => 260, 'height' => 120, 'text' => 'Introduction', 'color' => '4'],
            ['id' => 'n2', 'type' => 'text', 'x' => 360, 'y' => 0, 'width' => 260, 'height' => 120, 'text' => 'Case'],
            ['id' => 'n3', 'type' => 'text', 'x' => 360, 'y' => 180, 'width' => 260, 'height' => 120, 'text' => 'Quiz'],
            ['id' => 'n4', 'type' => 'text', 'x' => 720, 'y' => 0, 'width' => 260, 'height' => 120, 'text' => "Passed\n\npassed", 'color' => '6'],
            ['id' => 'n5', 'type' => 'text', 'x' => 720, 'y' => 180, 'width' => 260, 'height' => 120, 'text' => "Failed\n\nfailed", 'color' => '6'],
        ], $canvas['nodes']);
        self::assertSame(['id' => 'e1', 'fromNode' => 'n1', 'fromSide' => 'right', 'toNode' => 'n2', 'toSide' => 'left', 'label' => 'Read the case'], $canvas['edges'][0]);
        self::assertCount(6, $canvas['edges']);
        self::assertSame(['e6', 'n3', 'n5', 'A guess'], [$canvas['edges'][5]['id'], $canvas['edges'][5]['fromNode'], $canvas['edges'][5]['toNode'], $canvas['edges'][5]['label']]);
    }

    public function testUnreachableNodesGoToALastColumn(): void
    {
        $story = new Story('s', 'B', [
            new Node('A', NodeKind::Ending),
            new Node('B', choices: [new Choice('go', 'Go', 'C')]),
            new Node('C', choices: [new Choice('go', 'Go', 'D')]),
            new Node('D', NodeKind::Ending),
            new Node('E'),
        ]);
        $nodes = new CanvasExporter()->toArray($story)['nodes'];

        self::assertSame([[3 * 360, 0], [0, 0], [360, 0], [720, 0], [3 * 360, 180]], array_map(static fn (array $node): array => [$node['x'], $node['y']], $nodes));
        self::assertSame('4', $nodes[1]['color']);
        self::assertSame('6', $nodes[0]['color']);
        self::assertArrayNotHasKey('color', $nodes[4]);
    }

    public function testAStartThatEndsIsGreen(): void
    {
        $canvas = new CanvasExporter()->toArray(new Story('s', 'A', [new Node('A', NodeKind::Ending)]));

        self::assertSame('4', $canvas['nodes'][0]['color']);
        self::assertSame([], $canvas['edges']);
    }

    public function testTheJsonForm(): void
    {
        $json = new CanvasExporter()->toJson(new Story('s', 'A', [new Node('A', NodeKind::Ending, title: 'Fin / end')]));

        self::assertSame('{"nodes":[{"id":"n1","type":"text","x":0,"y":0,"width":260,"height":120,"text":"Fin / end","color":"4"}],"edges":[]}', $json);
    }
}
