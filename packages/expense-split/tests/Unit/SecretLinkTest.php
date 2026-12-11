<?php

declare(strict_types=1);

namespace Phil\ExpenseSplit\Tests\Unit;

use Phil\ExpenseSplit\Exception\InvalidGroup;
use Phil\ExpenseSplit\SecretLink;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SecretLink::class)]
final class SecretLinkTest extends TestCase
{
    public function testAnIssuedSecretIs256BitsInBase64url(): void
    {
        $link = SecretLink::issue();

        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/D', $link->token);
        self::assertNotSame($link->token, SecretLink::issue()->token);
        self::assertSame($link->token, SecretLink::fromToken($link->token)->token);
    }

    public function testTheDigestIsTheSha256OfTheToken(): void
    {
        $token = str_repeat('A', 42).'E';
        $link = SecretLink::fromToken($token);

        self::assertSame(hash('sha256', $token), $link->digest());
        self::assertTrue($link->matches(hash('sha256', $token)));
        self::assertFalse($link->matches(hash('sha256', str_repeat('A', 43))));
    }

    public function testATokenWithEveryAlphabetCharacterIsRead(): void
    {
        $token = '-_'.str_repeat('z9', 20).'Q';

        self::assertSame($token, SecretLink::fromToken($token)->token);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badTokens(): iterable
    {
        yield 'empty' => [''];
        yield 'too short' => [str_repeat('A', 42)];
        yield 'too long' => [str_repeat('A', 44)];
        yield 'padding' => [str_repeat('A', 42).'='];
        yield 'plus' => [str_repeat('A', 42).'+'];
        yield 'unused bits set' => [str_repeat('A', 42).'B'];
        yield 'new line' => [str_repeat('A', 43)."\n"];
    }

    #[DataProvider('badTokens')]
    public function testATokenNotIssuedSoIsRefused(string $token): void
    {
        $this->expectExceptionObject(InvalidGroup::because('the secret of the link is not 43 characters of base64url'));

        SecretLink::fromToken($token);
    }
}
