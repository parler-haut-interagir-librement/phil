<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads\Tests\Unit\Memory;

use Phil\DigitalDownloads\Memory\InMemoryCatalog;
use Phil\DigitalDownloads\Product;
use Phil\DigitalDownloads\Tests\Fixtures\Books;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InMemoryCatalog::class)]
final class InMemoryCatalogTest extends TestCase
{
    public function testTheCatalogueFindsItsProducts(): void
    {
        $catalog = new InMemoryCatalog([Books::guide(), Books::album()]);

        self::assertSame('guide', $catalog->product('guide')?->id);
        self::assertSame('album', $catalog->product('album')?->id);
        self::assertNull($catalog->product('poster'));
        self::assertNull(new InMemoryCatalog()->product('guide'));
    }

    public function testAProductIsReplacedByTheOneOfItsIdentifier(): void
    {
        $catalog = new InMemoryCatalog([Books::guide()]);
        $catalog->put(Books::guide(watermark: true));

        self::assertInstanceOf(Product::class, $catalog->product('guide'));
        self::assertTrue($catalog->product('guide')->watermark);
    }
}
