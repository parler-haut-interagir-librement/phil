<?php

declare(strict_types=1);

namespace Phil\ShoppableImages\Tests\Unit\Editor;

use Phil\ShoppableImages\Editor\EditedImage;
use Phil\ShoppableImages\Editor\HotspotDraft;
use Phil\ShoppableImages\Exception\InvalidShoppableImage;
use Phil\ShoppableImages\Hotspot;
use Phil\ShoppableImages\Position;
use Phil\ShoppableImages\ShoppableImage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(EditedImage::class)]
#[CoversClass(HotspotDraft::class)]
final class EditedImageTest extends TestCase
{
    public function testAnImageBeingWrittenMayHaveNoHotspotYet(): void
    {
        $image = new EditedImage('/salon.jpg', 'A living room', 1200, 800);

        self::assertSame([[], null], [$image->drafts, $image->problem]);
    }

    public function testTheHotspotsOfAnImageAreShownInPercents(): void
    {
        $image = EditedImage::of(new ShoppableImage('/salon.jpg', 'A living room', 1200, 800, [new Hotspot(new Position(1205, 10_000), 'LAMP')]));

        self::assertEquals(new EditedImage('/salon.jpg', 'A living room', 1200, 800, [new HotspotDraft('LAMP', '12.05', '100')]), $image);
    }

    public function testAnImageWithoutATextAlternativeIsRefused(): void
    {
        $this->expectException(InvalidShoppableImage::class);
        $this->expectExceptionMessageIsOrContains('has a text alternative');

        new EditedImage('/salon.jpg', '', 1200, 800);
    }
}
