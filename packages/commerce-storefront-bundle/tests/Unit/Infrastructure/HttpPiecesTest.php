<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\CartCookie;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\PrivatePages;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * The cart's cookie, and the headers of the private pages.
 */
#[CoversClass(CartCookie::class)]
#[CoversClass(PrivatePages::class)]
final class HttpPiecesTest extends TestCase
{
    public function testTheCookieIsReadAndWritten(): void
    {
        $cookie = new CartCookie('cart', true, 10);
        self::assertNull($cookie->token(new Request()));
        self::assertNull($cookie->token(new Request(cookies: ['cart' => ''])));
        self::assertSame('abc', $cookie->token(new Request(cookies: ['cart' => 'abc'])));

        $response = new Response();
        $cookie->attach($response, 'token', new DateTimeImmutable('2026-11-21 10:00:00 UTC'));
        $written = $response->headers->getCookies()[0];

        self::assertSame('cart', $written->getName());
        self::assertSame('token', $written->getValue());
        self::assertTrue($written->isSecure());
        self::assertTrue($written->isHttpOnly());
        self::assertFalse($written->isRaw());
        self::assertSame(Cookie::SAMESITE_LAX, $written->getSameSite());
        self::assertSame('/', $written->getPath());
        self::assertNull($written->getDomain());
        self::assertSame(new DateTimeImmutable('2026-12-01 10:00:00 UTC')->getTimestamp(), $written->getExpiresTime());
    }

    public function testThePrivatePagesAreNeverStored(): void
    {
        $private = $this->respond(true);
        self::assertSame('no-store, private', $private->headers->get('Cache-Control'));
        self::assertSame('same-origin', $private->headers->get('Referrer-Policy'));
        self::assertSame('noindex', $private->headers->get('X-Robots-Tag'));

        $kept = new Response();
        $kept->headers->set('Referrer-Policy', 'no-referrer');
        self::assertSame('no-referrer', $this->respond(true, $kept)->headers->get('Referrer-Policy'));

        $public = $this->respond(false);
        self::assertFalse($public->headers->has('X-Robots-Tag'));
        self::assertFalse($public->headers->has('Referrer-Policy'));
        self::assertFalse($this->respond('1')->headers->has('X-Robots-Tag'), 'Only the route default true marks a page.');
    }

    private function respond(mixed $private, ?Response $response = null): Response
    {
        $request = new Request();
        $request->attributes->set(PrivatePages::ROUTE_DEFAULT, $private);
        $response ??= new Response();
        new PrivatePages()(new ResponseEvent(self::createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, $response));

        return $response;
    }

    public function testTheCookieDefaultsAreSecureAndLastAMonth(): void
    {
        $response = new Response();
        new CartCookie()->attach($response, 'token', new DateTimeImmutable('2026-11-21 10:00:00 UTC'));
        $written = $response->headers->getCookies()[0];

        self::assertSame(CartCookie::DEFAULT_NAME, $written->getName());
        self::assertTrue($written->isSecure());
        self::assertSame(new DateTimeImmutable('2026-12-21 10:00:00 UTC')->getTimestamp(), $written->getExpiresTime());
        self::assertSame('abc', new CartCookie()->token(new Request(cookies: [CartCookie::DEFAULT_NAME => 'abc'])));
    }
}
