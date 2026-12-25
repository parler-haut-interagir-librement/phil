<?php

declare(strict_types=1);

namespace Phil\ShoppableImages\Tests\Unit;

use Phil\ShoppableImages\AddToCart;
use Phil\ShoppableImages\Exception\InvalidShoppableImage;
use Phil\ShoppableImages\Html;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(AddToCart::class)]
#[CoversClass(Html::class)]
#[CoversClass(InvalidShoppableImage::class)]
final class AddToCartTest extends TestCase
{
    public function testItKeepsAPathOfTheSiteAndUpToTwentyFields(): void
    {
        $fields = array_fill_keys(range(1, 20), 'x');
        $form = new AddToCart('/cart/add?back=1', $fields);

        self::assertSame(['/cart/add?back=1', $fields], [$form->action, $form->fields]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function otherSites(): iterable
    {
        yield 'https' => ['https://shop.example/cart'];
        yield 'protocol-relative' => ['//evil.example'];
        yield 'backslash' => ['/\evil.example'];
        yield 'tab, dropped by a browser, then another site' => ["/\t/evil.example"];
        yield 'relative' => ['cart'];
        yield 'empty' => [''];
    }

    #[DataProvider('otherSites')]
    public function testTheTokenOfTheFormGoesToNoOtherSite(string $action): void
    {
        $this->expectException(InvalidShoppableImage::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('at a path of the site; got "%s".', $action));

        new AddToCart($action, []);
    }

    public function testTwentyOneFieldsAreRefused(): void
    {
        $this->expectException(InvalidShoppableImage::class);
        $this->expectExceptionMessageIsOrContains('at most 20 fields; got 21.');

        new AddToCart('/cart', array_fill_keys(range(1, 21), 'x'));
    }

    public function testAFieldWithoutANameIsRefused(): void
    {
        $this->expectException(InvalidShoppableImage::class);
        $this->expectExceptionMessageIsOrContains('has a name');

        new AddToCart('/cart', ['sku' => 'LAMP', '' => 'x']);
    }
}
