<?php

declare(strict_types=1);

namespace Phil\ShareLinks\Tests\Unit;

use Phil\ShareLinks\Exception\InvalidShareLink;
use Phil\ShareLinks\TokenHasher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(TokenHasher::class)]
#[CoversClass(InvalidShareLink::class)]
final class TokenHasherTest extends TestCase
{
    public function testATokenIs43CharactersOfBase64UrlAndNeverRepeats(): void
    {
        $tokens = [];
        for ($i = 0; $i < 50; ++$i) {
            $token = TokenHasher::generate();
            self::assertMatchesRegularExpression('/\A[A-Za-z0-9_-]{43}\z/', $token);
            self::assertTrue(TokenHasher::isWellFormed($token));
            $tokens[$token] = true;
        }

        self::assertCount(50, $tokens);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedTokens(): iterable
    {
        yield 'empty' => [''];
        yield 'too short' => [str_repeat('a', 42)];
        yield 'too long' => [str_repeat('a', 44)];
        yield 'padding' => [str_repeat('a', 42).'='];
        yield 'plus of base64' => [str_repeat('a', 42).'+'];
        yield 'slash of a path' => [str_repeat('a', 42).'/'];
        yield 'trailing new line' => [str_repeat('a', 43)."\n"];
    }

    #[DataProvider('malformedTokens')]
    public function testAMalformedTokenIsToldApart(string $token): void
    {
        self::assertFalse(TokenHasher::isWellFormed($token));
    }

    public function testTheHashIsKeyedAndBoundToOpeningALink(): void
    {
        $secret = str_repeat('k', 32);
        $token = str_repeat('t', 43);

        self::assertSame(hash_hmac('sha256', $token, hash_hkdf('sha256', $secret, 32, 'phil_share_links.token')), new TokenHasher($secret)->hash($token));
        self::assertNotSame(new TokenHasher($secret)->hash($token), new TokenHasher(str_repeat('j', 32))->hash($token));
    }

    public function testItRefusesAShortSecret(): void
    {
        $this->expectException(InvalidShareLink::class);
        $this->expectExceptionMessageIs('The share link is invalid: the secret holds at least 32 bytes.');

        new TokenHasher(str_repeat('k', 31));
    }
}
