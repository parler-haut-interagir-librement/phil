<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Tests\Support;

use Phil\CollabWhiteboard\Point;
use Phil\CollabWhiteboard\Scene;
use Phil\CollabWhiteboard\Stroke;
use Phil\CollabWhiteboard\StrokeKind;
use Phil\JsonCanvas\Canvas;
use Phil\JsonCanvas\Edge;
use Phil\JsonCanvas\Node\TextNode;
use Phil\JsonCanvas\Rectangle;

/**
 * Boards the tests share: two cards joined by an edge, and two strokes over them.
 */
final class Boards
{
    public static function text(string $id, int $x = 0, int $y = 0, string $text = 'Note'): TextNode
    {
        return new TextNode($id, new Rectangle($x, $y, 100, 50), $text);
    }

    /**
     * @param list<array{int, int}> $points
     */
    public static function stroke(string $id, array $points = [[0, 0], [10, 10]], StrokeKind $kind = StrokeKind::Freehand): Stroke
    {
        return new Stroke($id, $kind, array_map(static fn (array $point): Point => new Point($point[0], $point[1]), $points));
    }

    public static function scene(): Scene
    {
        return new Scene(
            new Canvas([self::text('a'), self::text('b', 200, 0)], [new Edge('e', 'a', 'b')]),
            [self::stroke('s1'), self::stroke('s2', [[50, 50], [60, 70]])],
        );
    }
}
