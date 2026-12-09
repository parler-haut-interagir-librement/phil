<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Tests\Unit;

use Phil\CuratedLists\ItemView;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ItemView::class)]
final class ItemViewTest extends TestCase
{
    public function testALabelAndAnAddressAreKept(): void
    {
        $view = new ItemView('Dune', 'https://example.com/books/dune');

        self::assertSame('Dune', $view->label);
        self::assertSame('https://example.com/books/dune', $view->url);
        self::assertNull(new ItemView('Dune')->url);
    }

    public function testTheLabelIsMadeSafeRatherThanRefused(): void
    {
        self::assertSame('Dune Messiah', new ItemView("  Dune\n\t\u{200B}Messiah \r")->label);
        self::assertSame('Dune?', new ItemView("Dune\xff")->label);
        self::assertSame(str_repeat('é', 200), new ItemView(str_repeat('é', 201))->label);
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function addresses(): iterable
    {
        yield 'http' => ['http://example.com/', 'http://example.com/'];
        yield 'normalized' => ['HTTPS://Example.COM/a b', 'https://example.com/a%20b'];
        yield 'a name in Unicode' => ['https://café.example/', 'https://xn--caf-dma.example/'];
        yield 'angle brackets' => ['https://example.com/<a>?q=<b>#<c>', 'https://example.com/%3Ca%3E?q=%3Cb%3E#%3Cc%3E'];
        yield 'relative' => ['/books/dune', null];
        yield 'a script' => ['javascript:alert(1)', null];
        yield 'data' => ['data:text/html,<b>', null];
        yield 'a mail address' => ['mailto:ada@example.com', null];
        yield 'not an address' => ['http://', null];
    }

    #[DataProvider('addresses')]
    public function testOnlyAnAbsoluteWebAddressIsKept(string $url, ?string $kept): void
    {
        self::assertSame($kept, new ItemView('Dune', $url)->url);
    }
}
