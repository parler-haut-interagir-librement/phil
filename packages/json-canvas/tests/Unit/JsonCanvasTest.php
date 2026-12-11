<?php

declare(strict_types=1);

namespace Phil\JsonCanvas\Tests\Unit;

use Phil\JsonCanvas\Canvas;
use Phil\JsonCanvas\Exception\InvalidCanvas;
use Phil\JsonCanvas\JsonCanvas;
use Phil\JsonCanvas\Node\TextNode;
use Phil\JsonCanvas\Rectangle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(JsonCanvas::class)]
#[CoversClass(InvalidCanvas::class)]
final class JsonCanvasTest extends TestCase
{
    /**
     * A file as Obsidian writes it: tabs, the fields in the order of the specification, and a field of its own.
     */
    private const string OBSIDIAN = <<<'JSON'
        {
        	"nodes": [
        		{
        			"id": "6f0ad84f44ce9c17",
        			"type": "text",
        			"text": "# Plot\n\nThe heist — à l'aube",
        			"x": -180,
        			"y": -60,
        			"width": 250,
        			"height": 60,
        			"color": "4"
        		},
        		{
        			"id": "a1b2c3d4e5f60718",
        			"type": "file",
        			"file": "maps/city.png",
        			"x": 120,
        			"y": -60,
        			"width": 400,
        			"height": 400,
        			"styleAttributes": {}
        		}
        	],
        	"edges": [
        		{
        			"id": "0123456789abcdef",
        			"fromNode": "6f0ad84f44ce9c17",
        			"fromSide": "right",
        			"toNode": "a1b2c3d4e5f60718",
        			"toSide": "left",
        			"label": "https://jsoncanvas.org/"
        		}
        	]
        }
        JSON;

    public function testAFileWrittenByObsidianIsWrittenBackUnchanged(): void
    {
        self::assertSame(self::OBSIDIAN, JsonCanvas::encode(JsonCanvas::decode(self::OBSIDIAN)));
    }

    public function testTheCompactFormHasNoWhitespace(): void
    {
        $canvas = new Canvas([new TextNode('a', new Rectangle(0, 0, 10, 10), 'a/b é')]);

        self::assertSame(
            '{"nodes":[{"id":"a","type":"text","text":"a/b é","x":0,"y":0,"width":10,"height":10}],"edges":[]}',
            JsonCanvas::encode($canvas, pretty: false),
        );
    }

    public function testTheIndentOfNestedExtensionsIsTabs(): void
    {
        $canvas = new Canvas(extra: ['app:deep' => ['a' => ['b' => 1.0]]]);

        self::assertSame(
            "{\n\t\"nodes\": [],\n\t\"edges\": [],\n\t\"app:deep\": {\n\t\t\"a\": {\n\t\t\t\"b\": 1.0\n\t\t}\n\t}\n}",
            JsonCanvas::encode($canvas),
        );
    }

    public function testAnEmptyDocumentIsAnEmptyCanvas(): void
    {
        $canvas = JsonCanvas::decode('{}');

        self::assertSame([], $canvas->nodes);
        self::assertSame([], $canvas->edges);
        self::assertSame("{\n\t\"nodes\": [],\n\t\"edges\": []\n}", JsonCanvas::encode($canvas));
    }

    public function testTextThatIsNotJsonIsRefused(): void
    {
        $this->expectException(InvalidCanvas::class);
        $this->expectExceptionMessageIs('The canvas is invalid: it is not JSON (Syntax error).');

        JsonCanvas::decode('{"nodes": [');
    }

    public function testADocumentNestedTooDeeplyIsRefused(): void
    {
        $this->expectException(InvalidCanvas::class);
        $this->expectExceptionMessageIs('The canvas is invalid: it is not JSON (Maximum stack depth exceeded).');

        JsonCanvas::decode('{"app:x":'.str_repeat('[', 63).str_repeat(']', 63).'}');
    }

    public function testAnExtensionUpToTheDepthLimitIsRead(): void
    {
        $nested = str_repeat('[', 62).str_repeat(']', 62);

        self::assertSame(
            '{"nodes":[],"edges":[],"app:x":'.$nested.'}',
            JsonCanvas::encode(JsonCanvas::decode('{"app:x":'.$nested.'}'), pretty: false),
        );
    }

    public function testAStringThatIsNotUtf8CannotBeWritten(): void
    {
        $canvas = new Canvas([new TextNode('a', new Rectangle(0, 0, 10, 10), "\xB1")]);

        $this->expectException(InvalidCanvas::class);
        $this->expectExceptionMessageIs('The canvas is invalid: it cannot be written as JSON (Malformed UTF-8 characters, possibly incorrectly encoded).');

        JsonCanvas::encode($canvas);
    }
}
