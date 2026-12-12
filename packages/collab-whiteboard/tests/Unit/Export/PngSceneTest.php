<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Tests\Unit\Export;

use Phil\CollabWhiteboard\Exception\InvalidWhiteboard;
use Phil\CollabWhiteboard\Export\PngScene;
use Phil\CollabWhiteboard\Limits;
use Phil\CollabWhiteboard\Scene;
use Phil\CollabWhiteboard\Tests\Support\Boards;
use Phil\CollabWhiteboard\WhiteboardFile;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PngScene::class)]
#[CoversClass(InvalidWhiteboard::class)]
final class PngSceneTest extends TestCase
{
    /** A PNG of one transparent pixel. */
    private const string PIXEL = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    public function testTheBoardRidesInAnItxtChunkBeforeTheEnd(): void
    {
        $png = $this->pixel();
        $scene = Boards::scene();
        $embedded = new PngScene()->embed($png, $scene);
        $json = WhiteboardFile::encode($scene, pretty: false);
        $data = "phil-collab-whiteboard\0\0\0\0\0".$json;

        self::assertSame(
            substr($png, 0, -12).pack('N', \strlen($data)).'iTXt'.$data.pack('N', crc32('iTXt'.$data)).substr($png, -12),
            $embedded,
        );
        self::assertEquals($scene, new PngScene()->extract($embedded));
    }

    public function testEmbeddingAgainReplacesTheBoard(): void
    {
        $png = new PngScene()->embed($this->pixel(), Boards::scene());
        $again = new PngScene()->embed($png, new Scene());

        self::assertEquals(new Scene(), new PngScene()->extract($again));
        self::assertSame(\strlen($this->pixel()) + 12 + \strlen("phil-collab-whiteboard\0\0\0\0\0{\"nodes\":[],\"edges\":[]}"), \strlen($again));
    }

    public function testOtherTextChunksAreKept(): void
    {
        $png = $this->pixel();
        $comment = $this->chunk('iTXt', "Comment\0\0\0\0\0Hello");
        $other = $this->chunk('iTXt', "phil-collab-whiteboard\0\1\0\0\0compressed");
        $withComment = substr($png, 0, -12).$comment.$other.substr($png, -12);

        $embedded = new PngScene()->embed($withComment, new Scene());

        self::assertStringContainsString($comment.$other, $embedded);
        self::assertEquals(new Scene(), new PngScene()->extract($embedded));
    }

    public function testAnImageWithoutABoardIsRefused(): void
    {
        $this->expectExceptionObject(InvalidWhiteboard::because('The image carries no board.'));

        new PngScene()->extract($this->pixel());
    }

    public function testWhatIsNotAPngIsRefused(): void
    {
        $this->expectExceptionObject(InvalidWhiteboard::because('The image is not a PNG.'));

        new PngScene()->extract('GIF89a');
    }

    public function testAnImageWithoutAnEndIsRefused(): void
    {
        foreach ([substr($this->pixel(), 0, -12), substr($this->pixel(), 0, -1)] as $png) {
            foreach ([static fn (PngScene $scene): mixed => $scene->extract($png), static fn (PngScene $scene): mixed => $scene->embed($png, new Scene())] as $read) {
                try {
                    $read(new PngScene());
                    self::fail('An image without its end was read.');
                } catch (InvalidWhiteboard $invalidWhiteboard) {
                    self::assertSame('The image has no end.', $invalidWhiteboard->getMessage());
                }
            }
        }
    }

    public function testAChunkThatRunsPastTheEndIsRefused(): void
    {
        $png = $this->pixel();
        $broken = substr($png, 0, 8).pack('N', 0x7FFFFFFF).substr($png, 12);

        $this->expectExceptionObject(InvalidWhiteboard::because('The chunk 49484452 of the image runs past its end.'));

        new PngScene()->extract($broken);
    }

    public function testAChunkOneBytePastTheEndIsRefused(): void
    {
        $tail = pack('N', 5).'tEXtabcd'.pack('N', crc32('tEXtabcd'));

        $this->expectExceptionObject(InvalidWhiteboard::because('The chunk 74455874 of the image runs past its end.'));

        new PngScene()->extract(substr(self::pixel(), 0, -12).$tail);
    }

    public function testAChunkThatJustFitsIsRead(): void
    {
        $png = $this->pixel();
        $iend = substr($png, -12);
        $last = $this->chunk('tEXt', "a\0b");

        self::assertSame($iend, substr(new PngScene()->embed(substr($png, 0, -12).$last.$iend, new Scene()), -12));
    }

    public function testADamagedChunkIsRefused(): void
    {
        $png = $this->pixel();
        $png[42] = "\xff";

        $this->expectExceptionObject(InvalidWhiteboard::because('The chunk 49444154 of the image is damaged.'));

        new PngScene()->extract($png);
    }

    public function testNothingIsReadPastTheEnd(): void
    {
        $board = $this->chunk('iTXt', "phil-collab-whiteboard\0\0\0\0\0".WhiteboardFile::encode(new Scene(), pretty: false));

        self::assertSame(new PngScene()->embed($this->pixel(), new Scene()), new PngScene()->embed($this->pixel().'trailing', new Scene()));

        $this->expectExceptionObject(InvalidWhiteboard::because('The image carries no board.'));

        new PngScene()->extract($this->pixel().$board);
    }

    public function testTheImageIsBoundedInBytes(): void
    {
        $png = new PngScene()->embed($this->pixel(), new Scene());
        new PngScene(new Limits(maxFileBytes: \strlen($png)))->extract($png);

        $this->expectExceptionObject(InvalidWhiteboard::because(\sprintf('A file of a board has at most %d bytes.', \strlen($png) - 1)));

        new PngScene(new Limits(maxFileBytes: \strlen($png) - 1))->extract($png);
    }

    public function testTheBoardIsCheckedAgainstTheLimits(): void
    {
        $png = new PngScene()->embed($this->pixel(), Boards::scene());

        $this->expectExceptionObject(InvalidWhiteboard::because('A board holds at most 1 elements.'));

        new PngScene(new Limits(maxElements: 1))->extract($png);
    }

    private function pixel(): string
    {
        return base64_decode(self::PIXEL, true);
    }

    private function chunk(string $type, string $data): string
    {
        return pack('N', \strlen($data)).$type.$data.pack('N', crc32($type.$data));
    }
}
