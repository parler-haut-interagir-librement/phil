<?php

declare(strict_types=1);

namespace Phil\AgeGateBundle\Tests\Unit\Http;

use Phil\AgeGateBundle\Infrastructure\Http\DeclarationGuard;
use Phil\AgeGateBundle\Tests\Unit\Fixture\Site;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DeclarationGuard::class)]
final class DeclarationGuardTest extends TestCase
{
    public function testTheTokenOfTheFormIsTrustedAndNoOther(): void
    {
        $guard = new Site()->guard;

        self::assertTrue($guard->isTrusted($guard->token()));
        self::assertFalse($guard->isTrusted('forged'));
        self::assertFalse($guard->isTrusted(''));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function targets(): iterable
    {
        yield 'a path' => ['/tables/7?seats=4', '/tables/7?seats=4'];
        yield 'the home page' => ['/', '/'];
        yield 'another host' => ['//elsewhere.example/tables', '/'];
        yield 'another host, by a backslash' => ['/\elsewhere.example', '/'];
        yield 'an address' => ['https://elsewhere.example/', '/'];
        yield 'a relative path' => ['tables/7', '/'];
        yield 'nothing' => ['', '/'];
        yield 'a header' => ["/tables\r\nSet-Cookie: a=b", '/'];
        yield 'a line feed at the end' => ["/tables\n", '/'];
        yield 'a delete' => ["/tables\x7F", '/'];
    }

    #[DataProvider('targets')]
    public function testTheVisitorGoesBackOnlyToAPathOfTheSite(string $target, string $expected): void
    {
        self::assertSame($expected, DeclarationGuard::target($target));
    }
}
