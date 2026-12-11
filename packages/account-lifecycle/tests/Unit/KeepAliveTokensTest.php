<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Tests\Unit;

use DateTimeImmutable;
use LogicException;
use Phil\AccountLifecycle\Exception\InvalidAccount;
use Phil\AccountLifecycle\Exception\InvalidKeys;
use Phil\AccountLifecycle\KeepAliveClaim;
use Phil\AccountLifecycle\KeepAliveTokens;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(KeepAliveTokens::class)]
#[CoversClass(KeepAliveClaim::class)]
#[CoversClass(InvalidKeys::class)]
final class KeepAliveTokensTest extends TestCase
{
    private const string KEY = 'k1-0123456789abcdef0123456789abcdef';

    private const string OLD_KEY = 'k0-0123456789abcdef0123456789abcdef';

    public function testATokenNamesItsAccountAndTheSecondOfItsWarning(): void
    {
        $tokens = new KeepAliveTokens([self::KEY]);
        $token = $tokens->issue('member-42', new DateTimeImmutable('2026-12-04T10:00:00.750000-05:00'));

        $claim = $tokens->verify($token);

        self::assertNotNull($claim);
        self::assertSame('member-42', $claim->accountId);
        self::assertSame('2026-12-04T15:00:00.000000+00:00', $claim->warnedAt->format('Y-m-d\TH:i:s.uP'));
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]+$/', $token);
    }

    public function testTheSameClaimGivesTheSameToken(): void
    {
        $tokens = new KeepAliveTokens([self::KEY]);
        $at = new DateTimeImmutable('2026-12-04T10:00:00Z');

        self::assertSame($tokens->issue('a', $at), $tokens->issue('a', $at));
        self::assertNotSame($tokens->issue('a', $at), $tokens->issue('b', $at));
        self::assertNotSame($tokens->issue('a', $at), $tokens->issue('a', $at->modify('+1 second')));
    }

    public function testTheLongestTokenHolds395Characters(): void
    {
        $tokens = new KeepAliveTokens([self::KEY]);
        $token = $tokens->issue(str_repeat('a', 255), new DateTimeImmutable('2026-12-04T10:00:00Z'));

        self::assertSame(KeepAliveTokens::MAX_LENGTH, \strlen($token));
        self::assertSame(str_repeat('a', 255), $tokens->verify($token)?->accountId);
    }

    public function testTheShortestTokenIsRead(): void
    {
        $tokens = new KeepAliveTokens([self::KEY]);

        $claim = $tokens->verify($tokens->issue('0', new DateTimeImmutable('@0')));

        self::assertNotNull($claim);
        self::assertSame('0', $claim->accountId);
        self::assertSame(0, $claim->warnedAt->getTimestamp());
    }

    public function testATokenOfAPreviousKeyStillVerifies(): void
    {
        $at = new DateTimeImmutable('2026-12-04T10:00:00Z');
        $old = new KeepAliveTokens([self::OLD_KEY])->issue('a', $at);
        $rotated = new KeepAliveTokens([self::KEY, self::OLD_KEY]);

        self::assertSame('a', $rotated->verify($old)?->accountId);
        self::assertSame(new KeepAliveTokens([self::KEY])->issue('a', $at), $rotated->issue('a', $at));
        self::assertSame('a', new KeepAliveTokens([self::OLD_KEY, self::KEY])->verify($rotated->issue('a', $at))?->accountId);
        self::assertNull(new KeepAliveTokens([self::KEY])->verify($old));
    }

    public function testTheContextSeparatesTokens(): void
    {
        $at = new DateTimeImmutable('2026-12-04T10:00:00Z');
        $token = new KeepAliveTokens([self::KEY], 'shop')->issue('a', $at);

        self::assertNull(new KeepAliveTokens([self::KEY], 'forum')->verify($token));
        self::assertNull(new KeepAliveTokens([self::KEY])->verify($token));
        self::assertSame('a', new KeepAliveTokens([self::KEY], 'shop')->verify($token)?->accountId);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function foreignTokens(): iterable
    {
        $tokens = new KeepAliveTokens([self::KEY]);
        $valid = $tokens->issue('member-42', new DateTimeImmutable('2026-12-04T10:00:00Z'));
        $raw = sodium_base642bin($valid, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);

        yield 'empty' => [''];
        yield 'padded' => [$valid.'='];
        yield 'standard alphabet' => [strtr($valid, '-_', '+/').'+'];
        yield 'space' => [' '.$valid];
        yield 'not canonical' => [substr($valid, 0, -1).(str_ends_with($valid, 'B') ? 'C' : 'B')];
        yield 'flipped byte' => [sodium_bin2base64(substr($raw, 0, 12)."\xFF".substr($raw, 13), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING)];
        yield 'truncated mac' => [sodium_bin2base64(substr($raw, 0, -1), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING)];
        yield 'mac alone' => [sodium_bin2base64(substr($raw, -32), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING)];
        yield 'header and mac, no account' => [self::signed("\x01".pack('J', 1))];
        yield 'other version' => [self::signed("\x02".pack('J', 1).'a')];
        yield 'control character' => [self::signed("\x01".pack('J', 1)."a\n")];
        yield 'account too long' => [self::signed("\x01".pack('J', 1).str_repeat('a', 256))];
    }

    #[DataProvider('foreignTokens')]
    public function testATokenThatIsNotOursIsRefused(string $token): void
    {
        self::assertNull(new KeepAliveTokens([self::KEY])->verify($token));
    }

    public function testATokenIsTheVersionTheSecondAndTheAccountSignedUnderTheContext(): void
    {
        $claim = new KeepAliveTokens([self::KEY])->verify(self::signed("\x01".pack('J', 1_700_000_000).'member-42'));

        self::assertSame('member-42', $claim?->accountId);
        self::assertSame(1_700_000_000, $claim->warnedAt->getTimestamp());
        self::assertSame(new KeepAliveTokens([self::KEY])->issue('member-42', new DateTimeImmutable('@1700000000')), self::signed("\x01".pack('J', 1_700_000_000).'member-42'));
    }

    public function testATokenOverTheLengthIsRefusedBeforeItIsRead(): void
    {
        $tokens = new KeepAliveTokens([self::KEY]);

        self::assertNull($tokens->verify(str_repeat('A', KeepAliveTokens::MAX_LENGTH + 1)));
        self::assertNull($tokens->verify(self::signed("\x01".pack('J', 1).str_repeat('a', 256))));
    }

    public function testAnInvalidAccountIsNotSigned(): void
    {
        $this->expectException(InvalidAccount::class);
        new KeepAliveTokens([self::KEY])->issue('', new DateTimeImmutable());
    }

    public function testThirtyTwoKeysAreTheMost(): void
    {
        $keys = array_map(static fn (int $i): string => str_pad((string) $i, 32, 'k'), range(1, 32));
        $tokens = new KeepAliveTokens($keys);
        $last = new KeepAliveTokens([$keys[31]])->issue('a', new DateTimeImmutable('@1'));

        self::assertSame('a', $tokens->verify($last)?->accountId);

        $this->expectException(InvalidKeys::class);
        $this->expectExceptionMessageIsOrContains('Invalid keep-alive keys: 1 to 32 keys sign and verify; got 33.');
        new KeepAliveTokens([...$keys, self::KEY]);
    }

    /**
     * @return iterable<string, array{list<string>, string, string}>
     */
    public static function invalidKeys(): iterable
    {
        yield 'none' => [[], 'keep-alive', '1 to 32 keys sign and verify; got 0'];
        yield 'short' => [[str_repeat('k', 31)], 'keep-alive', 'key 0 holds 31 bytes; a key holds 32 or more'];
        yield 'second short' => [[self::KEY, 'short'], 'keep-alive', 'key 1 holds 5 bytes; a key holds 32 or more'];
        yield 'empty context' => [[self::KEY], '', 'the context of the tokens is not empty'];
    }

    /**
     * @param list<string> $keys
     */
    #[DataProvider('invalidKeys')]
    public function testInvalidKeysAreRefused(array $keys, string $context, string $message): void
    {
        $this->expectException(InvalidKeys::class);
        $this->expectExceptionMessageIsOrContains('Invalid keep-alive keys: '.$message.'.');
        new KeepAliveTokens($keys, $context);
    }

    public function testAKeyOfThirtyTwoBytesIsEnough(): void
    {
        self::assertNotSame('', new KeepAliveTokens([str_repeat('k', 32)])->issue('a', new DateTimeImmutable()));
    }

    public function testTheKeysAreHiddenFromDumps(): void
    {
        $tokens = new KeepAliveTokens([self::KEY, self::OLD_KEY], 'shop');

        self::assertSame(['keys' => '2 hidden', 'context' => 'shop'], $tokens->__debugInfo());
        self::assertStringNotContainsString(self::KEY, print_r($tokens, true));
    }

    public function testTheKeysAreNotSerialized(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('Keep-alive keys are not serialized.');
        serialize(new KeepAliveTokens([self::KEY]));
    }

    public function testTheKeysAreNotUnserialized(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('Keep-alive keys are not unserialized.');
        new KeepAliveTokens([self::KEY])->__unserialize([]);
    }

    private static function signed(string $payload): string
    {
        $context = 'phil/account-lifecycle keep-alive';
        $mac = hash_hmac('sha256', pack('N', \strlen($context)).$context.$payload, self::KEY, true);

        return sodium_bin2base64($payload.$mac, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }
}
