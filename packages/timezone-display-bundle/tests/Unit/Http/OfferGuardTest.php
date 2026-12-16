<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Tests\Unit\Http;

use Phil\TimezoneDisplayBundle\Infrastructure\Http\OfferGuard;
use Phil\TimezoneDisplayBundle\Tests\Unit\Fixture\Site;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(OfferGuard::class)]
final class OfferGuardTest extends TestCase
{
    public function testOnlyTheTokenOfTheOfferIsTrusted(): void
    {
        $guard = new Site()->guard;

        self::assertTrue($guard->isTrusted($guard->token()));
        self::assertFalse($guard->isTrusted(''));
        self::assertFalse($guard->isTrusted('forged'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function targets(): iterable
    {
        yield 'a path' => ['/events/7', '/events/7'];
        yield 'a path and its query' => ['/events/7?day=2#time', '/events/7?day=2#time'];
        yield 'the home page' => ['/', '/'];
        yield 'nothing' => ['', '/'];
        yield 'another host' => ['//elsewhere.example/', '/'];
        yield 'another host, by a backslash' => ['/\elsewhere.example/', '/'];
        yield 'an absolute address' => ['https://elsewhere.example/', '/'];
        yield 'a relative path' => ['events/7', '/'];
        yield 'a line break that would split the header' => ["/events\r\nSet-Cookie: a=b", '/'];
        yield 'a line break at the end' => ["/events\n", '/'];
        yield 'a delete character' => ["/events\x7F", '/'];
        yield 'a tab' => ["/\tevents", '/'];
        yield 'a non-ASCII path' => ['/événements', '/événements'];
    }

    #[DataProvider('targets')]
    public function testOnlyAPathOfThisSiteIsATarget(string $target, string $expected): void
    {
        self::assertSame($expected, OfferGuard::target($target));
    }
}
