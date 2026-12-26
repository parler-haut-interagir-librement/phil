<?php

declare(strict_types=1);

namespace Phil\ShoppableImages\Tests\Unit;

use Phil\ShoppableImages\Exception\InvalidShoppableImage;
use Phil\ShoppableImages\Html;
use Phil\ShoppableImages\InMemoryProductCards;
use Phil\ShoppableImages\ProductCard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProductCard::class)]
#[CoversClass(Html::class)]
#[CoversClass(InMemoryProductCards::class)]
#[CoversClass(InvalidShoppableImage::class)]
final class ProductCardTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function pages(): iterable
    {
        yield 'https' => ['https://shop.example/lamp'];
        yield 'http, any case' => ['HTTP://shop.example/lamp'];
        yield 'path of the site' => ['/products/lamp'];
        yield 'root of the site' => ['/'];
        yield 'path with a query, a fragment and accents' => ['/produits/épée?taille=2#prix'];
        yield 'address further than its host' => ['https://shop.example:8443/lamp?a=1#b'];
    }

    #[DataProvider('pages')]
    public function testAProductPageIsAnHttpAddressOrAPath(string $url): void
    {
        self::assertSame($url, new ProductCard('LAMP', 'Lamp', $url)->url);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refused(): iterable
    {
        yield 'script' => ['javascript:alert(1)'];
        yield 'data' => ['data:text/html,<script>'];
        yield 'protocol-relative' => ['//evil.example/lamp'];
        yield 'backslash, read as protocol-relative' => ['/\\evil.example'];
        yield 'relative' => ['products/lamp'];
        yield 'https without host' => ['https:///lamp'];
        yield 'https before a space' => ['https:// evil'];
        yield 'empty' => [''];
        yield 'tab, dropped by a browser, then another site' => ["/\t/evil.example"];
        yield 'line feed, dropped the same way' => ["/\n/evil.example"];
        yield 'carriage return' => ["/\r/evil.example"];
        yield 'null byte' => ["/lamp\0"];
        yield 'delete' => ["/lamp\x7F"];
        yield 'ending with a line break' => ["/lamp\n"];
        yield 'https with a backslash host' => ['https://\\evil.example'];
        yield 'https with a tab' => ["https://shop.example/\tlamp"];
        yield 'https with a delete' => ["https://shop.example/\x7F"];
        yield 'https ending with a line break' => ["https://shop.example/lamp\n"];
        yield 'address further in' => [' https://shop.example/lamp'];
    }

    #[DataProvider('refused')]
    public function testAnyOtherAddressIsRefused(string $url): void
    {
        $this->expectException(InvalidShoppableImage::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('got "%s"', $url));

        new ProductCard('LAMP', 'Lamp', $url);
    }

    public function testACardNamesItsProduct(): void
    {
        $this->expectException(InvalidShoppableImage::class);
        $this->expectExceptionMessageIsOrContains('names its product');

        new ProductCard('LAMP', ' ', '/lamp');
    }

    public function testTheCardsInMemoryAreTheOnesAskedByTheirSku(): void
    {
        $lamp = new ProductCard('LAMP', 'Lamp', '/lamp');
        $sofa = new ProductCard('SOFA', 'Sofa', '/sofa');

        self::assertSame(['SOFA' => $sofa], new InMemoryProductCards($lamp, $sofa)->cards(['SOFA', 'RUG']));
    }
}
