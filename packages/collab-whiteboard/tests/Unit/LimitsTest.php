<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Tests\Unit;

use Phil\CollabWhiteboard\Exception\InvalidWhiteboard;
use Phil\CollabWhiteboard\Limits;
use Phil\CollabWhiteboard\Point;
use Phil\CollabWhiteboard\Scene;
use Phil\CollabWhiteboard\Stroke;
use Phil\CollabWhiteboard\StrokeKind;
use Phil\CollabWhiteboard\Tests\Support\Boards;
use Phil\CollabWhiteboard\WhiteboardFile;
use Phil\JsonCanvas\Canvas;
use Phil\JsonCanvas\Edge;
use Phil\JsonCanvas\Node\FileNode;
use Phil\JsonCanvas\Node\GroupNode;
use Phil\JsonCanvas\Node\LinkNode;
use Phil\JsonCanvas\Node\Node;
use Phil\JsonCanvas\Node\TextNode;
use Phil\JsonCanvas\Node\UnknownNode;
use Phil\JsonCanvas\Rectangle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;

#[CoversClass(Limits::class)]
#[CoversClass(InvalidWhiteboard::class)]
final class LimitsTest extends TestCase
{
    public function testTheDefaults(): void
    {
        $limits = new Limits();

        self::assertSame(5_000, $limits->maxElements);
        self::assertSame(250_000, $limits->maxPoints);
        self::assertSame(5_000, $limits->maxStrokePoints);
        self::assertSame(20_000, $limits->maxTextBytes);
        self::assertSame(10_000_000, $limits->maxCoordinate);
        self::assertSame(64, $limits->maxStrokeWidth);
        self::assertSame(16_777_216, $limits->maxFileBytes);
        self::assertSame(524_288, $limits->maxOperationBytes);
    }

    public function testEveryLimitIsAtLeast1(): void
    {
        self::assertSame(1, new Limits(1, 1, 1, 1, 1, 1, 1, 1)->maxOperationBytes);

        $this->expectExceptionObject(InvalidWhiteboard::because('The limit maxPoints is at least 1.'));

        new Limits(maxPoints: 0);
    }

    public function testTheLargestCoordinateLeavesRoomForAMove(): void
    {
        self::assertSame(intdiv(\PHP_INT_MAX, 4), new Limits(maxCoordinate: intdiv(\PHP_INT_MAX, 4))->maxCoordinate);

        $this->expectExceptionObject(InvalidWhiteboard::because(\sprintf('The largest coordinate is at most %d.', intdiv(\PHP_INT_MAX, 4))));

        new Limits(maxCoordinate: intdiv(\PHP_INT_MAX, 4) + 1);
    }

    #[DoesNotPerformAssertions]
    public function testABoardAtItsLimitsPasses(): void
    {
        $limits = new Limits(maxElements: 5, maxPoints: 4, maxStrokePoints: 2, maxTextBytes: 4, maxCoordinate: 300, maxStrokeWidth: 2);
        $scene = Boards::scene();

        $limits->check($scene);
    }

    /**
     * @return iterable<string, array{Limits, Scene, string}>
     */
    public static function boardsPastALimit(): iterable
    {
        $scene = Boards::scene();

        yield 'elements' => [new Limits(maxElements: 4), $scene, 'A board holds at most 4 elements.'];
        yield 'points' => [new Limits(maxPoints: 3), $scene, 'The strokes of a board have at most 3 points together.'];
        yield 'points of a stroke' => [new Limits(maxStrokePoints: 1), $scene, 'The stroke "s1" has more than 1 points.'];
        yield 'width' => [new Limits(maxStrokeWidth: 1), $scene, 'The stroke "s1" is wider than 1 units.'];
        yield 'coordinate of a card' => [new Limits(maxCoordinate: 199), $scene, '"b" lies more than 199 units from the origin.'];
        yield 'abscissa of a stroke' => [new Limits(maxCoordinate: 9), new Scene(strokes: [Boards::stroke('s', [[-10, 0]])]), '"s" lies more than 9 units'];
        yield 'ordinate of a stroke' => [new Limits(maxCoordinate: 9), new Scene(strokes: [Boards::stroke('s', [[0, 10]])]), '"s" lies more than 9 units'];
        yield 'text' => [new Limits(maxTextBytes: 3), $scene, 'A text of "a" has more than 3 bytes.'];
        yield 'edge label' => [new Limits(maxTextBytes: 3), new Scene(new Canvas([Boards::text('a', text: ''), Boards::text('b', text: '')], [new Edge('e', 'a', 'b', label: 'long')])), 'A text of "e" has more than 3 bytes.'];
        yield 'size as JSON' => [new Limits(maxFileBytes: 100), $scene, 'A file of a board has at most 100 bytes.'];
    }

    #[DataProvider('boardsPastALimit')]
    public function testABoardPastALimitIsRefused(Limits $limits, Scene $scene, string $message): void
    {
        $this->expectException(InvalidWhiteboard::class);
        $this->expectExceptionMessageIsOrContains($message);

        $limits->check($scene);
    }

    public function testTheSizeAsJsonIsThatOfTheCompactFile(): void
    {
        $scene = Boards::scene();
        $bytes = \strlen(WhiteboardFile::encode($scene, pretty: false));

        new Limits(maxFileBytes: $bytes)->check($scene);

        $this->expectException(InvalidWhiteboard::class);

        new Limits(maxFileBytes: $bytes - 1)->check($scene);
    }

    /**
     * @return iterable<string, array{Node, int}>
     */
    public static function nodeTexts(): iterable
    {
        $box = new Rectangle(0, 0, 1, 1);

        yield 'text' => [new TextNode('n', $box, 'abcd'), 4];
        yield 'link' => [new LinkNode('n', $box, 'http'), 4];
        yield 'file and subpath' => [new FileNode('n', $box, 'ab', '#c'), 4];
        yield 'label and background' => [new GroupNode('n', $box, 'ab', 'cd'), 4];
    }

    #[DataProvider('nodeTexts')]
    public function testTheTextOfEachTypeOfCardIsBounded(Node $node, int $bytes): void
    {
        new Limits(maxTextBytes: $bytes)->checkNode($node);

        $this->expectException(InvalidWhiteboard::class);

        new Limits(maxTextBytes: $bytes - 1)->checkNode($node);
    }

    #[DoesNotPerformAssertions]
    public function testACardOfAnUnknownTypeHasNoTextToBound(): void
    {
        new Limits(maxTextBytes: 1)->checkNode(new UnknownNode('shape', 'n', new Rectangle(0, 0, 1, 1)));
    }

    public function testTheTextIsCountedInBytes(): void
    {
        $this->expectException(InvalidWhiteboard::class);

        new Limits(maxTextBytes: 1)->checkNode(new TextNode('n', new Rectangle(0, 0, 1, 1), 'é'));
    }

    /**
     * @return iterable<string, array{Rectangle}>
     */
    public static function boxesPastTheLimit(): iterable
    {
        yield 'x' => [new Rectangle(-11, 0, 0, 0)];
        yield 'y' => [new Rectangle(0, 11, 0, 0)];
        yield 'width' => [new Rectangle(0, 0, 11, 0)];
        yield 'height' => [new Rectangle(0, 0, 0, 11)];
    }

    #[DataProvider('boxesPastTheLimit')]
    public function testEveryPartOfABoxIsBounded(Rectangle $box): void
    {
        new Limits(maxCoordinate: 11)->checkNode(new TextNode('n', $box, ''));

        $this->expectExceptionObject(InvalidWhiteboard::because('"n" lies more than 10 units from the origin.'));

        new Limits(maxCoordinate: 10)->checkNode(new TextNode('n', $box, ''));
    }

    public function testTheSmallestIntegerIsPastEveryLimit(): void
    {
        $this->expectException(InvalidWhiteboard::class);

        new Limits(maxCoordinate: intdiv(\PHP_INT_MAX, 4))->checkCoordinate(\PHP_INT_MIN, 'p');
    }

    #[DoesNotPerformAssertions]
    public function testAStrokeAtItsLimitsPasses(): void
    {
        new Limits(maxStrokePoints: 2, maxCoordinate: 5, maxStrokeWidth: 3)->checkStroke(new Stroke('s', StrokeKind::Line, [new Point(-5, 5), new Point(5, -5)], 3));
    }

    public function testAFileAtItsLimitPasses(): void
    {
        new Limits(maxFileBytes: 3)->checkFile('abc');

        $this->expectExceptionObject(InvalidWhiteboard::because('A file of a board has at most 3 bytes.'));

        new Limits(maxFileBytes: 3)->checkFile('abcd');
    }

    public function testAnEdgeLabelAtItsLimitPasses(): void
    {
        new Limits(maxTextBytes: 2)->checkEdge(new Edge('e', 'a', 'b', label: 'ab'));
        new Limits(maxTextBytes: 2)->checkEdge(new Edge('e', 'a', 'b'));

        $this->expectException(InvalidWhiteboard::class);

        new Limits(maxTextBytes: 1)->checkEdge(new Edge('e', 'a', 'b', label: 'ab'));
    }
}
