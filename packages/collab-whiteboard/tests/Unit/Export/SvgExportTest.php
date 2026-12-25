<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Tests\Unit\Export;

use Phil\CollabWhiteboard\Exception\InvalidWhiteboard;
use Phil\CollabWhiteboard\Export\Palette;
use Phil\CollabWhiteboard\Export\SvgExport;
use Phil\CollabWhiteboard\Export\SvgWriter;
use Phil\CollabWhiteboard\Limits;
use Phil\CollabWhiteboard\Point;
use Phil\CollabWhiteboard\Scene;
use Phil\CollabWhiteboard\Stroke;
use Phil\CollabWhiteboard\StrokeKind;
use Phil\CollabWhiteboard\Tests\Support\Boards;
use Phil\JsonCanvas\Canvas;
use Phil\JsonCanvas\Color;
use Phil\JsonCanvas\Edge;
use Phil\JsonCanvas\EdgeEnd;
use Phil\JsonCanvas\Node\FileNode;
use Phil\JsonCanvas\Node\GroupNode;
use Phil\JsonCanvas\Node\LinkNode;
use Phil\JsonCanvas\Node\TextNode;
use Phil\JsonCanvas\Node\UnknownNode;
use Phil\JsonCanvas\Rectangle;
use Phil\JsonCanvas\Side;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(SvgExport::class)]
#[CoversClass(SvgWriter::class)]
#[CoversClass(InvalidWhiteboard::class)]
final class SvgExportTest extends TestCase
{
    private const string OPEN = '<svg xmlns="http://www.w3.org/2000/svg" ';

    public function testAnEmptyBoardIsTheMargin(): void
    {
        $svg = new SvgExport()->export(new Scene());

        self::assertSame(self::OPEN.'viewBox="-20 -20 40 40" width="40" height="40" font-family="sans-serif" font-size="16"><metadata>{"nodes":[],"edges":[]}</metadata></svg>', $svg);
        self::assertEquals(new Scene(), new SvgExport()->import($svg));
    }

    public function testTheBoardRoundTripsThroughItsImage(): void
    {
        $scene = new Scene(
            new Canvas([Boards::text('a', text: "É <b>\u{FFFE}</b>")], extra: ['app:empty' => new stdClass()]),
            [Boards::stroke('s', [[1, 2], [3, 4]])],
        );

        self::assertEquals($scene, new SvgExport()->import(new SvgExport()->export($scene)));
        self::assertStringContainsString('"text":"\\u00c9 <b>\\ufffe</b>"', html_entity_decode(new SvgExport()->export($scene)));
    }

    public function testTheViewHoldsTheBoardAndItsMargin(): void
    {
        $svg = new SvgExport()->export(new Scene(strokes: [Boards::stroke('s', [[-5, 10], [95, 60]])]));

        self::assertStringStartsWith(self::OPEN.'viewBox="-25 -10 140 90" width="140" height="90" ', $svg);
    }

    /**
     * @return iterable<string, array{Scene, string}>
     */
    public static function drawings(): iterable
    {
        $box = new Rectangle(0, 0, 100, 40);

        yield 'a text card' => [
            new Scene(new Canvas([new TextNode('a', $box, "One\nTwo")])),
            '<g><rect x="0" y="0" width="100" height="40" rx="8" fill="#ffffff" stroke="#7e7e7e" stroke-width="2"/><text x="12" y="28" fill="#222222"><tspan x="12" dy="0">One</tspan><tspan x="12" dy="1.25em">Two</tspan></text></g>',
        ];
        yield 'a colored card' => [
            new Scene(new Canvas([new TextNode('a', $box, '', Color::fromString('4'))])),
            '<g><rect x="0" y="0" width="100" height="40" rx="8" fill="#ffffff" stroke="#08b94e" stroke-width="2"/></g>',
        ];
        yield 'a link card' => [
            new Scene(new Canvas([new LinkNode('a', $box, 'https://example.com/?a=1&b=2')])),
            '<tspan x="12" dy="0">https://example.com/?a=1&amp;b=2</tspan>',
        ];
        yield 'a file card' => [
            new Scene(new Canvas([new FileNode('a', $box, 'Notes/Act.md', '#Scene 1')])),
            '<tspan x="12" dy="0">Notes/Act.md#Scene 1</tspan>',
        ];
        yield 'a card of an unknown type' => [
            new Scene(new Canvas([new UnknownNode('shape', 'a', $box)])),
            '<g><rect x="0" y="0" width="100" height="40" rx="8" fill="#ffffff" stroke="#7e7e7e" stroke-width="2" stroke-dasharray="6 4"/></g>',
        ];
        yield 'a group' => [
            new Scene(new Canvas([new GroupNode('g', $box, 'Act <1>', color: Color::fromString('#123456'))])),
            '<g><rect x="0" y="0" width="100" height="40" rx="8" fill="#123456" fill-opacity="0.08" stroke="#123456" stroke-width="2"/><text x="0" y="-8" fill="#222222"><tspan x="0" dy="0">Act &lt;1&gt;</tspan></text></g>',
        ];
        yield 'a group without a label' => [
            new Scene(new Canvas([new GroupNode('g', $box)])),
            '<g><rect x="0" y="0" width="100" height="40" rx="8" fill="#7e7e7e" fill-opacity="0.08" stroke="#7e7e7e" stroke-width="2"/></g>',
        ];
        yield 'a freehand line' => [
            new Scene(strokes: [Boards::stroke('s', [[0, 0], [5, 7], [10, 3]])]),
            '<polyline fill="none" stroke="#1e1e1e" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" points="0,0 5,7 10,3"/>',
        ];
        yield 'a dot' => [
            new Scene(strokes: [new Stroke('s', StrokeKind::Freehand, [new Point(4, 5)], 3, Color::fromString('2'))]),
            '<circle cx="4" cy="5" r="1.5" fill="#ec7500"/>',
        ];
        yield 'a line' => [
            new Scene(strokes: [Boards::stroke('s', [[0, 1], [10, 11]], StrokeKind::Line)]),
            '<line fill="none" stroke="#1e1e1e" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" x1="0" y1="1" x2="10" y2="11"/></svg>',
        ];
        yield 'an arrow' => [
            new Scene(strokes: [Boards::stroke('s', [[0, 0], [100, 0]], StrokeKind::Arrow)]),
            'x1="0" y1="0" x2="100" y2="0"/><g fill="#1e1e1e"><polygon stroke="none" points="100,0 88,6 88,-6"/></g>',
        ];
        yield 'a wide arrow' => [
            new Scene(strokes: [new Stroke('s', StrokeKind::Arrow, [new Point(0, 0), new Point(0, 100)], 5)]),
            '<polygon stroke="none" points="0,100 -7.5,85 7.5,85"/>',
        ];
        yield 'an arrow without a length' => [
            new Scene(strokes: [Boards::stroke('s', [[3, 3], [3, 3]], StrokeKind::Arrow)]),
            'x1="3" y1="3" x2="3" y2="3"/><g fill="#1e1e1e"/></svg>',
        ];
        yield 'a rectangle' => [
            new Scene(strokes: [Boards::stroke('s', [[10, 20], [0, 5]], StrokeKind::Rectangle)]),
            '<rect fill="none" stroke="#1e1e1e" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" x="0" y="5" width="10" height="15"/>',
        ];
        yield 'an ellipse' => [
            new Scene(strokes: [Boards::stroke('s', [[10, 20], [2, 5]], StrokeKind::Ellipse)]),
            '<ellipse fill="none" stroke="#1e1e1e" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" cx="6" cy="12.5" rx="4" ry="7.5"/>',
        ];
    }

    #[DataProvider('drawings')]
    public function testEachElementIsDrawn(Scene $scene, string $expected): void
    {
        self::assertStringContainsString($expected, new SvgExport()->export($scene));
    }

    /**
     * @return iterable<string, array{Rectangle, Rectangle, ?Side, ?Side, string}>
     */
    public static function edges(): iterable
    {
        $left = new Rectangle(0, 0, 100, 40);

        yield 'to the right' => [$left, new Rectangle(200, 0, 100, 40), null, null, 'x1="100" y1="20" x2="200" y2="20"'];
        yield 'to the left' => [$left, new Rectangle(-200, 0, 100, 40), null, null, 'x1="0" y1="20" x2="-100" y2="20"'];
        yield 'below' => [$left, new Rectangle(0, 100, 100, 40), null, null, 'x1="50" y1="40" x2="50" y2="100"'];
        yield 'above' => [$left, new Rectangle(0, -100, 100, 40), null, null, 'x1="50" y1="0" x2="50" y2="-60"'];
        yield 'diagonal, wider than tall' => [$left, new Rectangle(150, 120, 100, 40), null, null, 'x1="100" y1="20" x2="150" y2="140"'];
        yield 'diagonal, as wide as tall' => [$left, new Rectangle(100, 100, 100, 40), null, null, 'x1="100" y1="20" x2="100" y2="120"'];
        yield 'on the same spot' => [$left, $left, null, null, 'x1="100" y1="20" x2="100" y2="20"'];
        yield 'from named sides' => [$left, new Rectangle(200, 0, 100, 40), Side::Top, Side::Bottom, 'x1="50" y1="0" x2="250" y2="40"'];
        yield 'from the other named sides' => [$left, new Rectangle(200, 0, 100, 40), Side::Left, Side::Right, 'x1="0" y1="20" x2="300" y2="20"'];
        yield 'from an odd card' => [new Rectangle(0, 0, 5, 5), new Rectangle(0, 0, 5, 5), Side::Top, Side::Left, 'x1="2.5" y1="0" x2="0" y2="2.5"'];
    }

    #[DataProvider('edges')]
    public function testAnEdgeJoinsTheFacingSidesOrTheNamedOnes(Rectangle $from, Rectangle $to, ?Side $fromSide, ?Side $toSide, string $line): void
    {
        $scene = new Scene(new Canvas(
            [new TextNode('a', $from, ''), new TextNode('b', $to, '')],
            [new Edge('e', 'a', 'b', $fromSide, $toSide, toEnd: EdgeEnd::None)],
        ));

        self::assertStringContainsString('<g stroke="#1e1e1e" fill="#1e1e1e"><line '.$line.' stroke-width="2"/></g>', new SvgExport()->export($scene));
    }

    public function testAnEdgeHasItsArrowsColorAndLabel(): void
    {
        $scene = new Scene(new Canvas(
            [new TextNode('a', new Rectangle(0, 0, 100, 40), ''), new TextNode('b', new Rectangle(200, 0, 100, 40), '')],
            [new Edge('e', 'a', 'b', fromEnd: EdgeEnd::Arrow, color: Color::fromString('5'), label: 'then & now')],
        ));

        self::assertStringContainsString(
            '<g stroke="#00bfbc" fill="#00bfbc"><line x1="100" y1="20" x2="200" y2="20" stroke-width="2"/><polygon stroke="none" points="100,20 112,14 112,26"/><polygon stroke="none" points="200,20 188,26 188,14"/><text x="150" y="14" text-anchor="middle" stroke="none" fill="#222222">then &amp; now</text></g>',
            new SvgExport()->export($scene),
        );
    }

    public function testAnEmptyLabelIsNotDrawn(): void
    {
        $scene = new Scene(new Canvas(
            [new TextNode('a', new Rectangle(0, 0, 100, 40), ''), new TextNode('b', new Rectangle(200, 0, 100, 40), '')],
            [new Edge('e', 'a', 'b', label: '')],
        ));

        self::assertStringNotContainsString('<text', new SvgExport()->export($scene));
    }

    public function testTheTextIsShownAsWrittenAndMadePrintable(): void
    {
        $scene = new Scene(new Canvas([Boards::text('a', text: "<script>alert(1)</script>\u{1}\u{FFFF}\t\u{1F}")]));
        $svg = new SvgExport()->export($scene);

        self::assertStringContainsString('<tspan x="12" dy="0">&lt;script&gt;alert(1)&lt;/script&gt;'."\u{FFFD}\u{FFFD}\t\u{FFFD}</tspan>", $svg);
        self::assertStringNotContainsString('<script', $svg);
    }

    public function testAtMost200LinesOfACardAreDrawn(): void
    {
        $svg = new SvgExport()->export(new Scene(new Canvas([Boards::text('a', text: str_repeat("line\n", 250))])));

        self::assertSame(200, substr_count($svg, '<tspan'));
    }

    public function testThePaletteDrawsTheColors(): void
    {
        $palette = new Palette(ink: '#010101', line: '#020202', paper: '#030303', text: '#040404');
        $scene = new Scene(
            new Canvas([Boards::text('a'), Boards::text('b', 200)], [new Edge('e', 'a', 'b', label: 'x')]),
            [Boards::stroke('s')],
        );

        $svg = new SvgExport($palette)->export($scene);

        self::assertStringContainsString('fill="#030303" stroke="#020202"', $svg);
        self::assertStringContainsString('fill="#040404"', $svg);
        self::assertStringContainsString('<g stroke="#010101" fill="#010101">', $svg);
        self::assertStringContainsString('<polyline fill="none" stroke="#010101"', $svg);
    }

    public function testAnImageIsNeverRefusedForItsSize(): void
    {
        $svg = new SvgExport()->export(new Scene(new Canvas([Boards::text('a', text: str_repeat('a', 2_200_000))])));

        self::assertGreaterThan(4_194_304, \strlen($svg));
        self::assertStringEndsWith('</tspan></text></g></svg>', $svg);
    }

    public function testATextThatIsNotUtf8CannotBeDrawn(): void
    {
        $this->expectException(InvalidWhiteboard::class);
        $this->expectExceptionMessageIsOrContains('The board cannot be written as JSON: Malformed UTF-8');

        new SvgExport()->export(new Scene(new Canvas([Boards::text('a', text: "\xff")])));
    }

    public function testFractionsAndPathsKeepTheirFormInTheImage(): void
    {
        $svg = new SvgExport()->export(new Scene(new Canvas([Boards::text('a', text: 'a/b')], extra: ['app:ratio' => 1.0])));

        self::assertStringContainsString('"text":"a/b"', $svg);
        self::assertStringContainsString('"app:ratio":1.0', $svg);
    }

    public function testTheImageIsSanitized(): void
    {
        $svg = new SvgExport()->export(Boards::scene());

        self::assertStringNotContainsString('id=', $svg);
        self::assertStringStartsWith(self::OPEN, $svg);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function imagesThatAreNotExports(): iterable
    {
        yield 'not XML' => ['<svg', 'An export of a board is an SVG image.'];
        yield 'a document type' => ['<!DOCTYPE svg><svg/>', 'An export of a board declares no document type.'];
        yield 'a document type in UTF-16' => ["\xFF\xFE".implode("\0", str_split('<!DOCTYPE svg [<!ENTITY a "b">]><svg/>'))."\0", 'An export of a board declares no document type.'];
        yield 'an entity' => ['<svg><!entity x "y"></svg>', 'An export of a board declares no document type.'];
        yield 'no metadata' => ['<svg xmlns="http://www.w3.org/2000/svg"/>', 'The image carries no board.'];
        yield 'metadata of another namespace' => ['<svg><metadata>{}</metadata></svg>', 'The image carries no board.'];
        yield 'metadata that is not a board' => ['<svg xmlns="http://www.w3.org/2000/svg"><metadata>notes</metadata></svg>', 'it is not JSON'];
        yield 'empty metadata' => ['<svg xmlns="http://www.w3.org/2000/svg"><metadata/></svg>', 'it is not JSON'];
    }

    #[DataProvider('imagesThatAreNotExports')]
    public function testAnImageThatIsNotAnExportIsRefused(string $svg, string $message): void
    {
        $this->expectException(InvalidWhiteboard::class);
        $this->expectExceptionMessageIsOrContains($message);

        new SvgExport()->import($svg);
    }

    public function testTheFirstBoardOfTheImageIsRead(): void
    {
        $scene = new SvgExport()->import('<svg xmlns="http://www.w3.org/2000/svg"><g><metadata>{"nodes":[]}</metadata></g><metadata>broken</metadata></svg>');

        self::assertEquals(new Scene(), $scene);
    }

    public function testTheImageIsBoundedInBytes(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><metadata>{}</metadata></svg>';
        new SvgExport(limits: new Limits(maxFileBytes: \strlen($svg)))->import($svg);

        $this->expectException(InvalidWhiteboard::class);

        new SvgExport(limits: new Limits(maxFileBytes: \strlen($svg) - 1))->import($svg);
    }

    public function testTheBoardIsCheckedAgainstTheLimits(): void
    {
        $svg = new SvgExport()->export(Boards::scene());

        $this->expectExceptionObject(InvalidWhiteboard::because('A board holds at most 1 elements.'));

        new SvgExport(limits: new Limits(maxElements: 1))->import($svg);
    }

    public function testLibxmlErrorsAreLeftAsTheyWere(): void
    {
        foreach ([false, true] as $internal) {
            $previous = libxml_use_internal_errors($internal);

            try {
                new SvgExport()->import('<svg');
                self::fail('A broken image was read.');
            } catch (InvalidWhiteboard) {
            }

            self::assertSame([], libxml_get_errors());
            self::assertSame($internal, libxml_use_internal_errors($previous));
        }
    }
}
