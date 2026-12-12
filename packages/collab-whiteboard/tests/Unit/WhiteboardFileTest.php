<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Tests\Unit;

use Phil\CollabWhiteboard\Exception\InvalidWhiteboard;
use Phil\CollabWhiteboard\Limits;
use Phil\CollabWhiteboard\Scene;
use Phil\CollabWhiteboard\Tests\Support\Boards;
use Phil\CollabWhiteboard\WhiteboardFile;
use Phil\JsonCanvas\Canvas;
use Phil\JsonCanvas\Exception\InvalidCanvas;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(WhiteboardFile::class)]
#[CoversClass(InvalidWhiteboard::class)]
final class WhiteboardFileTest extends TestCase
{
    public function testABoardReadsBackAsItWasWritten(): void
    {
        $scene = Boards::scene();
        $json = WhiteboardFile::encode($scene);

        self::assertStringContainsString("\n\t\"nodes\": [", $json);
        self::assertEquals($scene, WhiteboardFile::decode($json));
        self::assertEquals($scene, WhiteboardFile::decode(WhiteboardFile::encode($scene, pretty: false)));
        self::assertStringNotContainsString("\n", WhiteboardFile::encode($scene, pretty: false));
    }

    public function testACanvasObsidianWroteComesBackByteForByte(): void
    {
        $obsidian = "{\n\t\"nodes\":[\n\t\t{\"id\":\"a\",\"type\":\"text\",\"text\":\"Hi\",\"x\":0,\"y\":0,\"width\":10,\"height\":10}\n\t],\n\t\"edges\":[]\n}";
        $scene = WhiteboardFile::decode($obsidian);

        self::assertSame([], $scene->strokes);
        self::assertSame(
            "{\n\t\"nodes\": [\n\t\t{\n\t\t\t\"id\": \"a\",\n\t\t\t\"type\": \"text\",\n\t\t\t\"text\": \"Hi\",\n\t\t\t\"x\": 0,\n\t\t\t\"y\": 0,\n\t\t\t\"width\": 10,\n\t\t\t\"height\": 10\n\t\t}\n\t],\n\t\"edges\": []\n}",
            WhiteboardFile::encode($scene),
        );
    }

    public function testAFileThatIsNotACanvasIsRefused(): void
    {
        try {
            WhiteboardFile::decode('{"nodes": 3}');
            self::fail('A canvas whose nodes are not a list is read.');
        } catch (InvalidWhiteboard $invalidWhiteboard) {
            self::assertInstanceOf(InvalidCanvas::class, $invalidWhiteboard->getPrevious());
            self::assertSame($invalidWhiteboard->getPrevious()->getMessage(), $invalidWhiteboard->getMessage());
        }
    }

    public function testAFilePastTheLimitsIsRefused(): void
    {
        $json = WhiteboardFile::encode(Boards::scene(), pretty: false);

        try {
            WhiteboardFile::decode($json, new Limits(maxFileBytes: \strlen($json) - 1));
            self::fail('A file past its size is read.');
        } catch (InvalidWhiteboard $invalidWhiteboard) {
            self::assertStringStartsWith('A file of a board', $invalidWhiteboard->getMessage());
        }

        $this->expectExceptionObject(InvalidWhiteboard::because('A board holds at most 4 elements.'));

        WhiteboardFile::decode($json, new Limits(maxElements: 4));
    }

    public function testTheFileIsBoundedAsReadNotOnlyAsWrittenAgain(): void
    {
        $pretty = WhiteboardFile::encode(Boards::scene());

        $this->expectExceptionObject(InvalidWhiteboard::because(\sprintf('A file of a board has at most %d bytes.', \strlen($pretty) - 1)));

        WhiteboardFile::decode($pretty, new Limits(maxFileBytes: \strlen($pretty) - 1));
    }

    public function testATextThatIsNotUtf8CannotBeWritten(): void
    {
        $this->expectException(InvalidWhiteboard::class);

        WhiteboardFile::encode(new Scene(new Canvas([Boards::text('a', text: "\xff")])));
    }
}
