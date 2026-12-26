<?php

declare(strict_types=1);

namespace Phil\ShoppableImages\Tests\Unit;

use Phil\ShoppableImages\Exception\InvalidShoppableImage;
use Phil\ShoppableImages\ShoppableImageLabels;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(ShoppableImageLabels::class)]
#[CoversClass(InvalidShoppableImage::class)]
final class ShoppableImageLabelsTest extends TestCase
{
    public function testTheWordsAreReadyInEnglishAndInFrench(): void
    {
        $english = ShoppableImageLabels::english();
        $french = ShoppableImageLabels::french();

        self::assertSame(['Products in this image', 'Add to cart'], [$english->products, $english->addToCart]);
        self::assertSame(['Produits de cette image', 'Ajouter au panier'], [$french->products, $french->addToCart]);
    }

    #[TestWith([' ', 'Add'])]
    #[TestWith(['Products', "\t"])]
    public function testAnEmptyTextIsRefused(string $products, string $addToCart): void
    {
        $this->expectException(InvalidShoppableImage::class);
        $this->expectExceptionMessageIsOrContains('have a text');

        new ShoppableImageLabels($products, $addToCart);
    }
}
