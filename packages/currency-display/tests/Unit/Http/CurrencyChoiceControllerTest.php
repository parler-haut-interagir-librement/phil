<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay\Tests\Unit\Http;

use Phil\CurrencyDisplay\Http\CurrencyChoiceController;
use Phil\CurrencyDisplay\VisitorCurrency;
use Phil\Money\Currency;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;

#[CoversClass(CurrencyChoiceController::class)]
final class CurrencyChoiceControllerTest extends TestCase
{
    public function testAnOfferedCurrencyIsKeptAYearAndTheVisitorGoesBack(): void
    {
        $before = time();
        $response = $this->controller()($this->post(['currency' => 'USD', 'return' => '/fr/boutique?page=2']));

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/fr/boutique?page=2', $response->getTargetUrl());

        $cookie = $this->cookie($response->headers->getCookies(), 'shop_currency');
        self::assertSame('USD', $cookie->getValue());
        self::assertSame('/', $cookie->getPath());
        self::assertTrue($cookie->isHttpOnly());
        self::assertFalse($cookie->isSecure());
        self::assertSame(Cookie::SAMESITE_LAX, $cookie->getSameSite());
        self::assertGreaterThanOrEqual(strtotime('+1 year', $before), $cookie->getExpiresTime());
        self::assertLessThanOrEqual(strtotime('+1 year', time()), $cookie->getExpiresTime());
    }

    public function testTheCookieIsSecureOverHttps(): void
    {
        $response = $this->controller()($this->post(['currency' => 'EUR'], 'https://shop.test/currency'));

        self::assertTrue($this->cookie($response->headers->getCookies(), 'shop_currency')->isSecure());
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function forgotten(): iterable
    {
        yield 'a currency not offered' => [['currency' => 'GBP']];
        yield 'a code in lowercase' => [['currency' => 'usd']];
        yield 'no currency' => [[]];
    }

    /**
     * @param array<string, string> $form
     */
    #[DataProvider('forgotten')]
    public function testAnythingElseForgetsTheChoice(array $form): void
    {
        $response = $this->controller()($this->post($form, 'https://shop.test/currency'));

        $cookie = $this->cookie($response->headers->getCookies(), 'shop_currency');
        self::assertTrue($cookie->isCleared());
        self::assertTrue($cookie->isSecure());
        self::assertSame(Cookie::SAMESITE_LAX, $cookie->getSameSite());
        self::assertSame('/', $response->getTargetUrl());
    }

    public function testTheCookieHasADefaultName(): void
    {
        $response = new CurrencyChoiceController(new VisitorCurrency(Currency::of('CAD')))($this->post(['currency' => 'CAD']));

        self::assertSame('CAD', $this->cookie($response->headers->getCookies(), 'phil_currency')->getValue());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function returns(): iterable
    {
        yield 'a path' => ['/fr/boutique', '/fr/boutique'];
        yield 'the home' => ['/', '/'];
        yield 'a query and a fragment' => ['/a?b=c#d', '/a?b=c#d'];
        yield 'a colon after the path' => ['/a:b', '/a:b'];
        yield 'nothing' => ['', '/'];
        yield 'another site' => ['https://evil.test/', '/'];
        yield 'a scheme-relative address' => ['//evil.test/', '/'];
        yield 'a backslash a browser reads as a slash' => ['/\evil.test/', '/'];
        yield 'a tab a browser drops' => ["/\t/evil.test/", '/'];
        yield 'a line break' => ["/a\nb", '/'];
        yield 'a line break at the end' => ["/a\n", '/'];
        yield 'a null byte' => ["/a\0", '/'];
        yield 'a delete character' => ["/a\x7F", '/'];
        yield 'a relative path' => ['fr/boutique', '/'];
        yield 'a path that does not start the text' => ['x/a', '/'];
    }

    #[DataProvider('returns')]
    public function testOnlyAPathOfTheSiteIsGoneBackTo(string $return, string $path): void
    {
        self::assertSame($path, CurrencyChoiceController::returnPath($return));
    }

    private function controller(): CurrencyChoiceController
    {
        return new CurrencyChoiceController(new VisitorCurrency(Currency::of('CAD'), Currency::of('USD'), Currency::of('EUR')), 'shop_currency');
    }

    /**
     * @param array<string, string> $form
     */
    private function post(array $form, string $uri = 'http://shop.test/currency'): Request
    {
        return Request::create($uri, 'POST', $form);
    }

    /**
     * @param array<Cookie> $cookies
     */
    private function cookie(array $cookies, string $name): Cookie
    {
        self::assertCount(1, $cookies);
        self::assertSame($name, $cookies[0]->getName());

        return $cookies[0];
    }
}
