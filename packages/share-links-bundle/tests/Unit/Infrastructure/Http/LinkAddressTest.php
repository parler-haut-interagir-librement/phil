<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Tests\Unit\Infrastructure\Http;

use Phil\ShareLinks\Exception\InvalidShareLink;
use Phil\ShareLinksBundle\Infrastructure\Http\LinkAddress;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(LinkAddress::class)]
final class LinkAddressTest extends TestCase
{
    private const string TOKEN = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJ-_01234';

    public function testTheTokenAloneOrAfterItsPrefix(): void
    {
        self::assertSame(self::TOKEN, LinkAddress::of(self::TOKEN));
        self::assertSame(self::TOKEN, LinkAddress::of(self::TOKEN, ''));
        self::assertSame('press-kit-2026.'.self::TOKEN, LinkAddress::of(self::TOKEN, 'press-kit-2026'));
        self::assertSame(self::TOKEN, LinkAddress::tokenOf('press-kit-2026.'.self::TOKEN));
        self::assertMatchesRegularExpression('{\A'.LinkAddress::REQUIREMENT.'\z}', 'press-kit-2026.'.self::TOKEN);
        self::assertSame(str_repeat('a', 80), LinkAddress::prefix(str_repeat('a', 80)));
        self::assertNull(LinkAddress::prefix(null));
    }

    #[TestWith(['Press'])]
    #[TestWith(['press--kit'])]
    #[TestWith(['-press'])]
    #[TestWith(['press-'])]
    #[TestWith(['press.kit'])]
    #[TestWith(["press\n"])]
    public function testAPrefixOfAnotherFormIsRefused(string $prefix): void
    {
        $this->expectException(InvalidShareLink::class);
        $this->expectExceptionMessageIsOrContains('a readable prefix is lowercase words');

        LinkAddress::of(self::TOKEN, $prefix);
    }

    public function testAPrefixPast80CharactersIsRefused(): void
    {
        $this->expectException(InvalidShareLink::class);

        LinkAddress::prefix(str_repeat('a', 81));
    }

    public function testATokenOfAnotherFormIsRefused(): void
    {
        $this->expectException(InvalidShareLink::class);
        $this->expectExceptionMessageIsOrContains('a token is 43 characters of base64url');

        LinkAddress::of('short', 'press');
    }
}
