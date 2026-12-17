<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Tests\Unit\Infrastructure\Http;

use DateTimeImmutable;
use Phil\ShareLinks\SharedResource;
use Phil\ShareLinks\ShareLink;
use Phil\ShareLinksBundle\Infrastructure\Http\PasswordCookie;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

#[CoversClass(PasswordCookie::class)]
final class PasswordCookieTest extends TestCase
{
    private const string SECRET = 'a secret of at least thirty-two bytes';

    public function testThePasswordIsSealedForItsLinkOnly(): void
    {
        $cookies = new PasswordCookie(self::SECRET);
        $cookie = $cookies->seal($this->link('l-1'), "open\0sesame", '/s/token', false);

        self::assertSame(PasswordCookie::NAME, $cookie->getName());
        self::assertStringNotContainsString('sesame', (string) $cookie->getValue());
        self::assertFalse($cookie->isSecure());
        self::assertSame("open\0sesame", $cookies->open($this->request((string) $cookie->getValue()), $this->link('l-1')));
        self::assertNull($cookies->open($this->request((string) $cookie->getValue()), $this->link('l-10')));
        self::assertNull($cookies->open($this->request((string) $cookie->getValue()), $this->link('l')));
        self::assertNull(new PasswordCookie(str_repeat('x', 32))->open($this->request((string) $cookie->getValue()), $this->link('l-1')));
        self::assertNotSame($cookie->getValue(), $cookies->seal($this->link('l-1'), "open\0sesame", '/s/token', false)->getValue());
    }

    public function testAnAlteredCookieOpensNothing(): void
    {
        $cookies = new PasswordCookie(self::SECRET);
        $value = (string) $cookies->seal($this->link('l-1'), 'open sesame', '/s/token', true)->getValue();
        $altered = substr($value, 0, -2).(str_ends_with($value, 'AA') ? 'BA' : 'AA');

        self::assertNull($cookies->open($this->request($altered), $this->link('l-1')));
    }

    #[TestWith([''])]
    #[TestWith(['not base64!'])]
    #[TestWith(['AAAA'])]
    #[TestWith(['AAAAAAAAAAAAAAAAAAAAAAAAAAA'])]
    #[TestWith(['AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA'])]
    public function testACookieOfAnotherShapeOpensNothing(string $value): void
    {
        self::assertNull(new PasswordCookie(self::SECRET)->open($this->request($value), $this->link('l-1')));
    }

    public function testWithoutACookieNothingOpens(): void
    {
        self::assertNull(new PasswordCookie(self::SECRET)->open(new Request(), $this->link('l-1')));
    }

    private function request(string $value): Request
    {
        return new Request(cookies: [PasswordCookie::NAME => $value]);
    }

    private function link(string $id): ShareLink
    {
        return new ShareLink($id, 'Beta testers', new SharedResource('document', '42'), false, 'h', 'owner', new DateTimeImmutable('2026-12-16'), null);
    }
}
