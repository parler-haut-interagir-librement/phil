<?php

declare(strict_types=1);

namespace Phil\ShoppableImages\Tests\Unit;

use Phil\ShoppableImages\Exception\InvalidShoppableImage;
use Phil\ShoppableImages\Hotspot;
use Phil\ShoppableImages\Html;
use Phil\ShoppableImages\Position;
use Phil\ShoppableImages\ShoppableImage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ShoppableImage::class)]
#[CoversClass(Hotspot::class)]
#[CoversClass(Html::class)]
#[CoversClass(InvalidShoppableImage::class)]
final class ShoppableImageTest extends TestCase
{
    public function testTheSkusAreListedOnceInTheOrderOfTheirFirstHotspot(): void
    {
        $image = new ShoppableImage('/salon.jpg', 'A living room', 1200, 800, [
            new Hotspot(new Position(10, 10), 'LAMP'),
            new Hotspot(new Position(20, 20), 'LAMP'),
            new Hotspot(new Position(30, 30), 'SOFA'),
        ]);

        self::assertSame(['LAMP', 'SOFA'], $image->skus());
    }

    /**
     * @return iterable<string, array{string, string, int, int, string}>
     */
    public static function incomplete(): iterable
    {
        yield 'no source' => [' ', 'A living room', 1200, 800, 'has a source'];
        yield 'no text alternative' => ['/salon.jpg', ' ', 1200, 800, 'has a text alternative'];
        yield 'no width' => ['/salon.jpg', 'A living room', 0, 800, 'got 0 × 800'];
        yield 'no height' => ['/salon.jpg', 'A living room', 1200, 0, 'got 1200 × 0'];
    }

    #[DataProvider('incomplete')]
    public function testAnIncompleteImageIsRefused(string $source, string $alternative, int $width, int $height, string $reason): void
    {
        $this->expectException(InvalidShoppableImage::class);
        $this->expectExceptionMessageIsOrContains($reason);

        new ShoppableImage($source, $alternative, $width, $height, [new Hotspot(new Position(0, 0), 'LAMP')]);
    }

    public function testTheSmallestImageIsAccepted(): void
    {
        $image = new ShoppableImage('/dot.png', 'A dot', 1, 1, [new Hotspot(new Position(0, 0), 'DOT')]);

        self::assertSame([1, 1], [$image->width, $image->height]);
    }

    public function testAnImageWithoutHotspotIsRefused(): void
    {
        $this->expectException(InvalidShoppableImage::class);
        $this->expectExceptionMessageIsOrContains('at least one hotspot');

        new ShoppableImage('/salon.jpg', 'A living room', 1200, 800, []);
    }

    public function testAHotspotWithoutSkuIsRefused(): void
    {
        $this->expectException(InvalidShoppableImage::class);
        $this->expectExceptionMessageIsOrContains('names the SKU');

        new Hotspot(new Position(0, 0), ' ');
    }

    public function testAnImageHasAtMostFiftyHotspots(): void
    {
        $hotspot = new Hotspot(new Position(0, 0), 'LAMP');

        self::assertCount(50, new ShoppableImage('/salon.jpg', 'A living room', 1200, 800, array_fill(0, 50, $hotspot))->hotspots);

        $this->expectException(InvalidShoppableImage::class);
        $this->expectExceptionMessageIsOrContains('at most 50 hotspots; got 51.');

        new ShoppableImage('/salon.jpg', 'A living room', 1200, 800, array_fill(0, 51, $hotspot));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function skus(): iterable
    {
        yield 'one character' => ['0'];
        yield 'with a space' => ['LAMP 01'];
        yield '64 characters' => [str_repeat('A', 64)];
        yield '64 accented characters, 128 bytes' => [str_repeat('é', 64)];
    }

    #[DataProvider('skus')]
    public function testASkuOfAtMost64CharactersIsAccepted(string $sku): void
    {
        self::assertTrue(Hotspot::isSku($sku));
        self::assertSame($sku, new Hotspot(new Position(0, 0), $sku)->sku);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedSkus(): iterable
    {
        yield '65 characters' => [str_repeat('A', 65)];
        yield '65 accented characters' => [str_repeat('é', 65)];
        yield 'control character' => ["LAMP\x01"];
        yield 'ending with a line break' => ["LAMP\n"];
        yield 'invalid UTF-8' => ["LAMP\xFF"];
    }

    #[DataProvider('refusedSkus')]
    public function testASkuNoProductCouldHaveIsRefused(string $sku): void
    {
        self::assertFalse(Hotspot::isSku($sku));

        $this->expectException(InvalidShoppableImage::class);
        $this->expectExceptionMessageIsOrContains('at most 64 characters of UTF-8');

        new Hotspot(new Position(0, 0), $sku);
    }

    public function testABlankIsNotASku(): void
    {
        self::assertSame([false, false], [Hotspot::isSku(''), Hotspot::isSku('  ')]);
    }
}
