<?php

declare(strict_types=1);

namespace Phil\CommercePaypalBundle\Tests\Unit\Infrastructure\Payment;

use InvalidArgumentException;
use Phil\CommercePaypalBundle\Infrastructure\Payment\ReturnPages;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReturnPages::class)]
final class ReturnPagesTest extends TestCase
{
    public function testTheOrderNumberIsWrittenInTheAddressesAndTheDescription(): void
    {
        $pages = new ReturnPages('https://shop.example/orders/{order}/paid', 'https://shop.example/cart?order={order}', 'Commande {order} — Boutique', 'Boutique');

        self::assertSame('https://shop.example/orders/A%2F1%20B/paid', $pages->returnUrlFor('A/1 B'));
        self::assertSame('https://shop.example/cart?order=A%2F1%20B', $pages->cancelUrlFor('A/1 B'));
        self::assertSame('Commande A/1 B — Boutique', $pages->descriptionFor('A/1 B'));
        self::assertSame('Boutique', $pages->brandName);
    }

    public function testTheDescriptionIsCutTo127Characters(): void
    {
        $pages = new ReturnPages('https://a.example/', 'https://a.example/', 'é{order}');

        self::assertSame('é'.str_repeat('1', 126), $pages->descriptionFor(str_repeat('1', 200)));
        self::assertSame('Order 7', new ReturnPages('https://a.example/', 'https://a.example/')->descriptionFor('7'));
        self::assertNull(new ReturnPages('https://a.example/', 'https://a.example/')->brandName);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function addresses(): iterable
    {
        yield 'http' => ['http://shop.example/paid', 'https://shop.example/'];
        yield 'relative' => ['/paid', 'https://shop.example/'];
        yield 'a space' => ['https://shop.example/a b', 'https://shop.example/'];
        yield 'a line feed' => ['https://shop.example/', "https://shop.example/\n"];
        yield 'not an address' => ['https://', 'https://shop.example/'];
        yield 'a cancel over http' => ['https://shop.example/', 'http://shop.example/'];
        yield 'the order number in the host' => ['https://{order}.shop.example/', 'https://shop.example/'];
    }

    #[DataProvider('addresses')]
    public function testTheBuyerGoesBackToAnHttpsAddress(string $return, string $cancel): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('PayPal sends the buyer back to an absolute https address.');

        new ReturnPages($return, $cancel);
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function texts(): iterable
    {
        yield 'an empty description' => ['', null];
        yield 'a description too long' => [str_repeat('é', 128), null];
        yield 'a description and a line feed' => ["Order\n", null];
        yield 'a description of a control character' => ["Order\x7F", null];
        yield 'an empty brand' => ['Order', ''];
        yield 'a brand too long' => ['Order', str_repeat('b', 128)];
        yield 'a brand and a line feed' => ['Order', "Shop\n"];
    }

    #[DataProvider('texts')]
    public function testTheTextsPayPalShowsArePrintableAndShort(string $description, ?string $brand): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('The description and the brand name PayPal shows are 1 to 127 printable characters.');

        new ReturnPages('https://a.example/', 'https://a.example/', $description, $brand);
    }

    public function testTextsOf127CharactersAreTaken(): void
    {
        $pages = new ReturnPages('https://a.example/', 'https://a.example/', str_repeat('é', 127), str_repeat('é', 127));

        self::assertSame(127, mb_strlen($pages->description));
    }
}
