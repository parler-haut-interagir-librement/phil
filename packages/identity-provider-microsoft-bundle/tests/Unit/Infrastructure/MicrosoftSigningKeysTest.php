<?php

declare(strict_types=1);

namespace Phil\IdentityProviderMicrosoftBundle\Tests\Unit\Infrastructure;

use Phil\IdentityProviderMicrosoftBundle\Infrastructure\Cache\MicrosoftSigningKeys;
use Phil\IdentityProviderMicrosoftBundle\Tests\Fixture\FakeMicrosoft;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

#[CoversClass(MicrosoftSigningKeys::class)]
final class MicrosoftSigningKeysTest extends TestCase
{
    private const string EVERY = FakeMicrosoft::HOST.'{tenantid}/v2.0';

    private const string ANOTHER = FakeMicrosoft::HOST.'9188040d-6c67-4c5b-b112-36a304b66dad/v2.0';

    #[DataProvider('sets')]
    public function testTheKeySetLastReadAnswers(mixed $set, string $token, bool $signs): void
    {
        $keys = new MicrosoftSigningKeys(new ArrayAdapter());

        self::assertSame($set, $keys->get('set', static fn (): mixed => $set));
        self::assertSame($signs, $keys->signs($token, FakeMicrosoft::TENANT));

        $keys->reset();
        self::assertFalse($keys->signs($token, FakeMicrosoft::TENANT));
    }

    /**
     * @return iterable<string, array{mixed, string, bool}>
     */
    public static function sets(): iterable
    {
        $token = FakeMicrosoft::sign([], ['kid' => 'a']);
        $key = FakeMicrosoft::publicKey('a', self::EVERY);

        yield 'one key' => [['keys' => [$key]], $token, true];
        yield 'among others' => [['keys' => [FakeMicrosoft::publicKey('b', self::ANOTHER), 'odd', ['issuer' => self::EVERY], $key]], $token, true];
        yield 'another key only' => [['keys' => [FakeMicrosoft::publicKey('b', self::EVERY)]], $token, false];
        yield 'two of the same name, the signer second' => [['keys' => [FakeMicrosoft::publicKey('a', self::EVERY, otherKey: true), $key]], $token, true];
        yield 'two of the same name, the signer of another issuer' => [['keys' => [FakeMicrosoft::publicKey('a', self::EVERY, otherKey: true), FakeMicrosoft::publicKey('a', self::ANOTHER)]], $token, false];
        yield 'the named key did not sign' => [['keys' => [FakeMicrosoft::publicKey('a', self::EVERY, otherKey: true), FakeMicrosoft::publicKey('b', self::EVERY)]], $token, false];
        yield 'an issuer that is a list' => [['keys' => [['issuer' => [self::EVERY]] + $key]], $token, false];
        yield 'no key' => [['keys' => []], $token, false];
        yield 'keys that are not a list' => [['keys' => 'a'], $token, false];
        yield 'not a set' => ['a', $token, false];
        yield 'a key named by a number' => [['keys' => [['kid' => 1] + $key]], FakeMicrosoft::sign([], ['kid' => 1]), false];
        $nested = array_reduce(range(3, 16), static fn (mixed $inner): array => [$inner], 'x');
        yield 'a header sixteen levels deep' => [['keys' => [$key]], FakeMicrosoft::sign([], ['kid' => 'a', 'more' => $nested]), true];
        yield 'a header one level deeper' => [['keys' => [$key]], FakeMicrosoft::sign([], ['kid' => 'a', 'more' => [$nested]]), false];
        yield 'a token that is not one' => [['keys' => [$key]], '***', false];
        yield 'a header that is not JSON' => [['keys' => [$key]], 'YWJj.YWJj', false];
        yield 'a header that is not an object' => [['keys' => [$key]], 'MQ.MQ', false];
    }

    public function testTheCacheIsTheOneItWraps(): void
    {
        $cache = new ArrayAdapter();
        $keys = new MicrosoftSigningKeys($cache);
        $keys->get('set', static fn (): array => ['keys' => []], null, $metadata);

        self::assertIsArray($metadata);
        self::assertTrue($cache->hasItem('set'));
        self::assertTrue($keys->delete('set'));
        self::assertFalse($cache->hasItem('set'));
    }
}
