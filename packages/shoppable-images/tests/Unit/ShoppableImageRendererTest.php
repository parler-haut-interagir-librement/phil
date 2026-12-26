<?php

declare(strict_types=1);

namespace Phil\ShoppableImages\Tests\Unit;

use Phil\ShoppableImages\AddToCart;
use Phil\ShoppableImages\Exception\InvalidShoppableImage;
use Phil\ShoppableImages\Hotspot;
use Phil\ShoppableImages\Html;
use Phil\ShoppableImages\InMemoryProductCards;
use Phil\ShoppableImages\Position;
use Phil\ShoppableImages\ProductCard;
use Phil\ShoppableImages\ShoppableImage;
use Phil\ShoppableImages\ShoppableImageLabels;
use Phil\ShoppableImages\ShoppableImageRenderer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ShoppableImageRenderer::class)]
#[CoversClass(Html::class)]
#[CoversClass(InvalidShoppableImage::class)]
final class ShoppableImageRendererTest extends TestCase
{
    public function testEachHotspotOpensTheCardOfItsProductAndTheListNamesEachProductOnce(): void
    {
        $renderer = new ShoppableImageRenderer(new InMemoryProductCards(
            new ProductCard('LAMP', 'Lamp', '/lamp', '49,00 $'),
            new ProductCard('SOFA', 'Sofa', 'https://shop.example/sofa'),
        ));
        $image = new ShoppableImage('/salon.jpg', 'A living room', 1200, 800, [
            new Hotspot(new Position(1250, 4000), 'LAMP'),
            new Hotspot(new Position(5000, 7525), 'SOFA'),
            new Hotspot(new Position(9000, 100), 'LAMP'),
        ]);

        self::assertSame(<<<'HTML'
            <figure class="shoppable-image" id="salon" data-controller="phil--shoppable-images--hotspots">
            <div class="shoppable-image__frame">
            <img src="/salon.jpg" alt="A living room" width="1200" height="800">
            <button type="button" class="shoppable-image__hotspot" data-phil--shoppable-images--hotspots-target="point" data-x="12.5%" data-y="40%" popovertarget="salon-1"><span class="shoppable-image__label">Lamp</span></button>
            <div class="shoppable-image__card" id="salon-1" popover role="dialog" aria-labelledby="salon-1-name" data-action="beforetoggle->phil--shoppable-images--hotspots#toggle"><a id="salon-1-name" href="/lamp">Lamp</a> <span class="shoppable-image__price">49,00 $</span></div>
            <button type="button" class="shoppable-image__hotspot" data-phil--shoppable-images--hotspots-target="point" data-x="50%" data-y="75.25%" popovertarget="salon-2"><span class="shoppable-image__label">Sofa</span></button>
            <div class="shoppable-image__card" id="salon-2" popover role="dialog" aria-labelledby="salon-2-name" data-action="beforetoggle->phil--shoppable-images--hotspots#toggle"><a id="salon-2-name" href="https://shop.example/sofa">Sofa</a></div>
            <button type="button" class="shoppable-image__hotspot" data-phil--shoppable-images--hotspots-target="point" data-x="90%" data-y="1%" popovertarget="salon-3"><span class="shoppable-image__label">Lamp</span></button>
            <div class="shoppable-image__card" id="salon-3" popover role="dialog" aria-labelledby="salon-3-name" data-action="beforetoggle->phil--shoppable-images--hotspots#toggle"><a id="salon-3-name" href="/lamp">Lamp</a> <span class="shoppable-image__price">49,00 $</span></div>
            </div>
            <ul class="shoppable-image__products" aria-label="Products in this image">
            <li><a id="salon-product-1-name" href="/lamp">Lamp</a> <span class="shoppable-image__price">49,00 $</span></li>
            <li><a id="salon-product-2-name" href="https://shop.example/sofa">Sofa</a></li>
            </ul>
            </figure>
            HTML, $renderer->render($image, 'salon'));
    }

    public function testTheHotspotsOfAnUnknownOrHiddenProductAreLeftOutAndTheOthersNumberedInOrder(): void
    {
        $renderer = new ShoppableImageRenderer(new InMemoryProductCards(new ProductCard('SOFA', 'Sofa', '/sofa')));
        $image = new ShoppableImage('/salon.jpg', 'A living room', 1200, 800, [
            new Hotspot(new Position(0, 0), 'HIDDEN'),
            new Hotspot(new Position(0, 0), 'SOFA'),
        ]);

        $html = $renderer->render($image, 'salon');

        self::assertStringContainsString('popovertarget="salon-1"><span class="shoppable-image__label">Sofa', $html);
        self::assertStringNotContainsString('salon-2', $html);
        self::assertStringContainsString("<ul class=\"shoppable-image__products\" aria-label=\"Products in this image\">\n<li><a id=\"salon-product-1-name\" href=\"/sofa\">Sofa</a></li>\n</ul>", $html);
    }

    public function testAnImageWithoutAProductToShowHasNoList(): void
    {
        $renderer = new ShoppableImageRenderer(new InMemoryProductCards());
        $image = new ShoppableImage('/salon.jpg', 'A living room', 1200, 800, [new Hotspot(new Position(0, 0), 'HIDDEN')]);

        self::assertSame(<<<'HTML'
            <figure class="shoppable-image" id="salon" data-controller="phil--shoppable-images--hotspots">
            <div class="shoppable-image__frame">
            <img src="/salon.jpg" alt="A living room" width="1200" height="800">
            </div>
            </figure>
            HTML, $renderer->render($image, 'salon'));
    }

    public function testEveryTextAndAddressIsEscaped(): void
    {
        $renderer = new ShoppableImageRenderer(new InMemoryProductCards(new ProductCard('X', '<b>"Lamp"</b> & \'co\'', '/x?a=1&b="2"', '<i>9 $</i>')));
        $image = new ShoppableImage('/a.jpg?w=1&h="2"', 'A <room> & "more"', 10, 10, [new Hotspot(new Position(0, 0), 'X')]);

        $html = $renderer->render($image, 'x');

        self::assertStringContainsString('<img src="/a.jpg?w=1&amp;h=&quot;2&quot;" alt="A &lt;room&gt; &amp; &quot;more&quot;"', $html);
        self::assertStringContainsString('<span class="shoppable-image__label">&lt;b&gt;&quot;Lamp&quot;&lt;/b&gt; &amp; &apos;co&apos;</span>', $html);
        self::assertStringContainsString('<a id="x-1-name" href="/x?a=1&amp;b=&quot;2&quot;">', $html);
        self::assertStringContainsString('<span class="shoppable-image__price">&lt;i&gt;9 $&lt;/i&gt;</span>', $html);
        self::assertStringNotContainsString('<b>', $html);
    }

    public function testInvalidUtf8IsReplacedRatherThanDroppingTheText(): void
    {
        $renderer = new ShoppableImageRenderer(new InMemoryProductCards(new ProductCard('X', "Lamp \xFF", '/x')));
        $image = new ShoppableImage('/a.jpg', 'Room', 10, 10, [new Hotspot(new Position(0, 0), 'X')]);

        self::assertStringContainsString("label\">Lamp \u{FFFD}</span>", $renderer->render($image, 'x'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badIds(): iterable
    {
        yield 'empty' => [''];
        yield 'starting with a digit' => ['1salon'];
        yield 'with a quote' => ['salon"'];
        yield 'with a space' => ['salon room'];
        yield 'ending with a line break' => ["salon\n"];
        yield 'with a dot' => ['salon.room'];
    }

    #[DataProvider('badIds')]
    public function testAnIdThatIsNotAnHtmlNameIsRefused(string $id): void
    {
        $renderer = new ShoppableImageRenderer(new InMemoryProductCards());
        $image = new ShoppableImage('/a.jpg', 'Room', 10, 10, [new Hotspot(new Position(0, 0), 'X')]);

        $this->expectException(InvalidShoppableImage::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('got "%s"', $id));

        $renderer->render($image, $id);
    }

    public function testAnIdOfLettersDigitsDashesAndUnderscoresIsAccepted(): void
    {
        $renderer = new ShoppableImageRenderer(new InMemoryProductCards());
        $image = new ShoppableImage('/a.jpg', 'Room', 10, 10, [new Hotspot(new Position(0, 0), 'X')]);

        self::assertStringStartsWith('<figure class="shoppable-image" id="Salon_2-b" ', $renderer->render($image, 'Salon_2-b'));
    }

    public function testAProductThatCanBeOrderedHasItsFormOnTheCardAndInTheList(): void
    {
        $form = new AddToCart('/cart?from=salon&x=1', ['sku' => 'LAMP', 'note' => '<b>"1"</b>', '7"' => '2', 8 => '3']);
        $renderer = new ShoppableImageRenderer(new InMemoryProductCards(new ProductCard('LAMP', 'Lamp', '/lamp', '49,00 $', $form)));

        $html = $renderer->render(new ShoppableImage('/a.jpg', 'Room', 10, 10, [new Hotspot(new Position(0, 0), 'LAMP')]), 'salon');

        $expected = '<a id="%1$s-name" href="/lamp">Lamp</a> <span class="shoppable-image__price">49,00 $</span>'
            .' <form class="shoppable-image__add" method="post" action="/cart?from=salon&amp;x=1">'
            .'<input type="hidden" name="sku" value="LAMP"><input type="hidden" name="note" value="&lt;b&gt;&quot;1&quot;&lt;/b&gt;">'
            .'<input type="hidden" name="7&quot;" value="2"><input type="hidden" name="8" value="3">'
            .'<button type="submit" id="%1$s-add" aria-labelledby="%1$s-add %1$s-name">Add to cart</button></form>';
        self::assertStringContainsString('#toggle">'.\sprintf($expected, 'salon-1').'</div>', $html);
        self::assertStringContainsString('<li>'.\sprintf($expected, 'salon-product-1').'</li>', $html);
    }

    public function testASkuOfDigitsFindsItsCard(): void
    {
        $renderer = new ShoppableImageRenderer(new InMemoryProductCards(new ProductCard('123', 'Lamp', '/lamp')));

        $html = $renderer->render(new ShoppableImage('/a.jpg', 'Room', 10, 10, [new Hotspot(new Position(0, 0), '123')]), 'salon');

        self::assertStringContainsString('<span class="shoppable-image__label">Lamp</span>', $html);
        self::assertStringContainsString('<li><a id="salon-product-1-name" href="/lamp">Lamp</a></li>', $html);
    }

    public function testTheWordsAreThoseOfTheRendererThenThoseOfTheImage(): void
    {
        $renderer = new ShoppableImageRenderer(
            new InMemoryProductCards(new ProductCard('LAMP', 'Lampe', '/lampe', null, new AddToCart('/panier', []))),
            ShoppableImageLabels::french(),
        );
        $image = new ShoppableImage('/a.jpg', 'Salon', 10, 10, [new Hotspot(new Position(0, 0), 'LAMP')]);

        $french = $renderer->render($image, 'salon');
        $own = $renderer->render($image, 'salon', new ShoppableImageLabels('"Products"', '<Buy>'));

        self::assertStringContainsString('aria-label="Produits de cette image"', $french);
        self::assertStringContainsString('>Ajouter au panier</button>', $french);
        self::assertStringContainsString('aria-label="&quot;Products&quot;"', $own);
        self::assertStringContainsString('>&lt;Buy&gt;</button>', $own);
    }

    public function testNoIdIsWrittenTwiceAndNoStyleAttributeAtAll(): void
    {
        $form = new AddToCart('/cart', []);
        $renderer = new ShoppableImageRenderer(new InMemoryProductCards(
            new ProductCard('LAMP', 'Lamp', '/lamp', null, $form),
            new ProductCard('SOFA', 'Sofa', '/sofa', null, $form),
        ));
        $html = $renderer->render(new ShoppableImage('/a.jpg', 'Room', 10, 10, [
            new Hotspot(new Position(0, 0), 'LAMP'),
            new Hotspot(new Position(1, 1), 'SOFA'),
            new Hotspot(new Position(2, 2), 'LAMP'),
        ]), 'salon');

        preg_match_all('/ id="([^"]*)"/', $html, $ids);

        self::assertCount(1 + 3 * 3 + 2 * 2, $ids[1]);
        self::assertSame($ids[1], array_values(array_unique($ids[1])));
        self::assertStringNotContainsString('style=', $html);
    }
}
