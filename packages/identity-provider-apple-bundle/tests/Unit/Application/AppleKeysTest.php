<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Tests\Unit\Application;

use Phil\IdentityProviderAppleBundle\Application\AppleKeys;
use Phil\IdentityProviderAppleBundle\Application\Exception\KeysUnavailable;
use Phil\IdentityProviderAppleBundle\Tests\Fixture\FakeApple;
use Phil\IdentityProviderAppleBundle\Tests\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\Exception\ServerException;

#[CoversClass(AppleKeys::class)]
#[CoversClass(KeysUnavailable::class)]
final class AppleKeysTest extends TestCase
{
    private FakeApple $apple;

    private MockClock $clock;

    private ArrayAdapter $pool;

    private RecordingLogger $logger;

    protected function setUp(): void
    {
        $this->apple = new FakeApple();
        $this->clock = new MockClock('@'.FakeApple::NOW);
        $this->pool = new ArrayAdapter(clock: $this->clock);
        $this->logger = new RecordingLogger();
    }

    public function testTheKeyIsReadOnceAndKeptForAnHour(): void
    {
        $key = $this->keys()->find(FakeApple::SIGNING_KEY_ID);

        self::assertSame(FakeApple::jwks()['keys'][0], $key);
        $this->clock->sleep(3599);
        self::assertSame($key, $this->keys()->find(FakeApple::SIGNING_KEY_ID));
        self::assertCount(1, $this->apple->requestsTo(FakeApple::KEYS));
        self::assertSame('GET', $this->apple->requests[0]['method']);

        $this->clock->sleep(1);
        self::assertSame($key, $this->keys()->find(FakeApple::SIGNING_KEY_ID));
        self::assertCount(2, $this->apple->requestsTo(FakeApple::KEYS));
        self::assertSame([], $this->logger->records);
    }

    public function testThePoolKeepsTheKeysTheirTimeAndNoRetry(): void
    {
        $this->keys()->find(FakeApple::SIGNING_KEY_ID);

        self::assertSame(['keys' => [FakeApple::SIGNING_KEY_ID => FakeApple::jwks()['keys'][0]], 'fetched_at' => FakeApple::NOW, 'retry_at' => 0], $this->pool->getItem(AppleKeys::CACHE_KEY)->get());
    }

    public function testAFailureWithNoSetKeptIsKeptWithItsRetry(): void
    {
        $this->apple->answers[FakeApple::KEYS] = FakeApple::json('{}', 500);

        try {
            $this->keys()->find(FakeApple::SIGNING_KEY_ID);
            self::fail('A key was served.');
        } catch (KeysUnavailable) {
            self::assertSame(['keys' => [], 'fetched_at' => null, 'retry_at' => FakeApple::NOW + 60], $this->pool->getItem(AppleKeys::CACHE_KEY)->get());
        }
    }

    public function testASetBothKeysOfWhichAreUsableKeepsBoth(): void
    {
        $this->apple->answers[FakeApple::KEYS] = FakeApple::json(json_encode(['keys' => [FakeApple::jwks('first')['keys'][0], FakeApple::jwks('second')['keys'][0]]], \JSON_THROW_ON_ERROR));

        self::assertSame('first', $this->keys()->find('first')['kid'] ?? null);
        self::assertSame('second', $this->keys()->find('second')['kid'] ?? null);
        self::assertCount(1, $this->apple->requestsTo(FakeApple::KEYS));
    }

    public function testASetReadADayAgoIsNotServed(): void
    {
        $this->pool = new ArrayAdapter();
        $this->keys()->find(FakeApple::SIGNING_KEY_ID);
        $this->clock->sleep(86_400);
        $this->apple->answers[FakeApple::KEYS] = FakeApple::json('{}', 500);

        $this->expectException(KeysUnavailable::class);
        $this->keys()->find(FakeApple::SIGNING_KEY_ID);
    }

    public function testAnUnusableSetServesTheOneKeptAndLogsWhy(): void
    {
        $key = $this->keys()->find(FakeApple::SIGNING_KEY_ID);
        $this->clock->sleep(3600);
        $this->apple->answers[FakeApple::KEYS] = FakeApple::json('{"keys":[]}');

        self::assertSame($key, $this->keys()->find(FakeApple::SIGNING_KEY_ID));
        self::assertSame("Apple's signing keys could not be read; the set read 3600 seconds ago is served: ".KeysUnavailable::unusable()->getMessage(), $this->logger->records[0]['message'] ?? null);
    }

    public function testAnUnknownKeyReadsTheSetAgainAtMostOnceAMinute(): void
    {
        self::assertNotNull($this->keys()->find(FakeApple::SIGNING_KEY_ID));
        $this->clock->sleep(59);
        self::assertNull($this->keys()->find('rotated'));
        self::assertCount(1, $this->apple->requestsTo(FakeApple::KEYS));

        $this->clock->sleep(1);
        $this->apple->answers[FakeApple::KEYS] = FakeApple::json(json_encode(FakeApple::jwks('rotated'), \JSON_THROW_ON_ERROR));
        self::assertSame('rotated', $this->keys()->find('rotated')['kid'] ?? null);
        self::assertCount(2, $this->apple->requestsTo(FakeApple::KEYS));
        self::assertNull($this->keys()->find(FakeApple::SIGNING_KEY_ID));
        self::assertCount(2, $this->apple->requestsTo(FakeApple::KEYS));
    }

    public function testWhileAppleIsUnreachableASetYoungerThanADayIsServedAndLogged(): void
    {
        $key = $this->keys()->find(FakeApple::SIGNING_KEY_ID);
        $this->clock->sleep(3600);
        $this->apple->answers[FakeApple::KEYS] = FakeApple::json('{"error":"unavailable"}', 503);

        self::assertSame($key, $this->keys()->find(FakeApple::SIGNING_KEY_ID));
        self::assertCount(2, $this->apple->requestsTo(FakeApple::KEYS));
        self::assertCount(1, $this->logger->records);
        self::assertSame(LogLevel::WARNING, $this->logger->records[0]['level']);
        self::assertSame('Apple\'s signing keys could not be read; the set read 3600 seconds ago is served: HTTP/1.1 503 returned for "https://appleid.apple.com/auth/keys".', $this->logger->records[0]['message']);

        $this->clock->sleep(59);
        self::assertSame($key, $this->keys()->find(FakeApple::SIGNING_KEY_ID));
        self::assertCount(2, $this->apple->requestsTo(FakeApple::KEYS));
        self::assertCount(1, $this->logger->records);

        $this->clock->sleep(1);
        unset($this->apple->answers[FakeApple::KEYS]);
        self::assertSame($key, $this->keys()->find(FakeApple::SIGNING_KEY_ID));
        self::assertCount(3, $this->apple->requestsTo(FakeApple::KEYS));
        $this->clock->sleep(3599);
        $this->keys()->find(FakeApple::SIGNING_KEY_ID);
        self::assertCount(3, $this->apple->requestsTo(FakeApple::KEYS));
    }

    public function testASetIsNeverServedPastADay(): void
    {
        $this->pool = new ArrayAdapter();
        self::assertNotNull($this->keys()->find(FakeApple::SIGNING_KEY_ID));
        $this->clock->sleep(86_399);
        $this->apple->answers[FakeApple::KEYS] = FakeApple::json('{}', 500);
        self::assertNotNull($this->keys()->find(FakeApple::SIGNING_KEY_ID));

        $this->clock->sleep(60);

        try {
            $this->keys()->find(FakeApple::SIGNING_KEY_ID);
            self::fail('A set older than a day was served.');
        } catch (KeysUnavailable $keysUnavailable) {
            self::assertSame("Apple's signing keys could not be read.", $keysUnavailable->getMessage());
            self::assertInstanceOf(ServerException::class, $keysUnavailable->getPrevious());
        }

        $this->expectExceptionObject(KeysUnavailable::stale());
        $this->keys()->find(FakeApple::SIGNING_KEY_ID);
    }

    public function testTheSetKeptExpiresAfterADay(): void
    {
        $this->keys()->find(FakeApple::SIGNING_KEY_ID);
        $this->clock->sleep(86_399);
        self::assertTrue($this->pool->getItem(AppleKeys::CACHE_KEY)->isHit());
        $this->clock->sleep(1);
        self::assertFalse($this->pool->getItem(AppleKeys::CACHE_KEY)->isHit());
    }

    public function testWithNoSetKeptAFailureIsThrownAndTriedAgainAMinuteLater(): void
    {
        $this->apple->answers[FakeApple::KEYS] = FakeApple::json('not json');

        try {
            $this->keys()->find(FakeApple::SIGNING_KEY_ID);
            self::fail('A key was served.');
        } catch (KeysUnavailable $keysUnavailable) {
            self::assertNotNull($keysUnavailable->getPrevious());
        }

        $this->clock->sleep(59);

        try {
            $this->keys()->find(FakeApple::SIGNING_KEY_ID);
            self::fail('A key was served.');
        } catch (KeysUnavailable $keysUnavailable) {
            self::assertSame("Apple's signing keys could not be read lately, and no copy younger than a day is kept.", $keysUnavailable->getMessage());
        }

        self::assertCount(1, $this->apple->requestsTo(FakeApple::KEYS));
        $this->clock->sleep(1);
        unset($this->apple->answers[FakeApple::KEYS]);
        self::assertNotNull($this->keys()->find(FakeApple::SIGNING_KEY_ID));
        self::assertSame([], $this->logger->records);
    }

    public function testAFailureIsNotLoggedWithoutALogger(): void
    {
        $this->keys()->find(FakeApple::SIGNING_KEY_ID);
        $this->clock->sleep(3600);
        $this->apple->answers[FakeApple::KEYS] = FakeApple::json('{}', 500);

        self::assertNotNull(new AppleKeys($this->apple->transport(), $this->pool, $this->clock)->find(FakeApple::SIGNING_KEY_ID));
    }

    #[DataProvider('unusableKeys')]
    public function testOnlyRsaSigningKeysAreKept(mixed $key): void
    {
        $valid = FakeApple::jwks('valid')['keys'][0];
        $this->apple->answers[FakeApple::KEYS] = FakeApple::json(json_encode(['keys' => [$key, $valid]], \JSON_THROW_ON_ERROR));

        self::assertNull($this->keys()->find(FakeApple::SIGNING_KEY_ID));
        self::assertSame($valid, $this->keys()->find('valid'));
        $held = $this->pool->getItem(AppleKeys::CACHE_KEY)->get();
        self::assertIsArray($held);
        self::assertIsArray($held['keys']);
        self::assertSame(['valid'], array_keys($held['keys']));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function unusableKeys(): iterable
    {
        $key = FakeApple::jwks()['keys'][0];

        yield 'not a key' => ['RSA'];
        yield 'an elliptic key' => [['kty' => 'EC'] + $key];
        yield 'an encryption key' => [['use' => 'enc'] + $key];
        yield 'a key without use' => [array_diff_key($key, ['use' => true])];
        yield 'a key of another algorithm' => [['alg' => 'RS384'] + $key];
        yield 'a key without identifier' => [array_diff_key($key, ['kid' => true])];
        yield 'a number as identifier' => [['kid' => 7] + $key];
        yield 'an empty identifier' => [['kid' => ''] + $key];
        yield 'an identifier too long' => [['kid' => str_repeat('k', 256)] + $key];
        yield 'a modulus that is not base64url' => [['n' => 'a+b/c='] + $key];
        yield 'an empty modulus' => [['n' => ''] + $key];
        yield 'a modulus too long' => [['n' => str_repeat('A', 2049)] + $key];
        yield 'a modulus with a line break after it' => [['n' => $key['n']."\n"] + $key];
        yield 'no exponent' => [array_diff_key($key, ['e' => true])];
        yield 'a number as exponent' => [['e' => 65537] + $key];
    }

    public function testAKeyWithoutAlgorithmIsKeptAsRs256AndItsOtherMembersDropped(): void
    {
        $key = FakeApple::jwks()['keys'][0];
        $this->apple->answers[FakeApple::KEYS] = FakeApple::json(json_encode(['keys' => [array_diff_key($key, ['alg' => true]) + ['x5c' => ['MII']]]], \JSON_THROW_ON_ERROR));

        self::assertSame(['kty' => 'RSA', 'use' => 'sig', 'alg' => 'RS256', 'kid' => FakeApple::SIGNING_KEY_ID, 'n' => $key['n'], 'e' => $key['e']], $this->keys()->find(FakeApple::SIGNING_KEY_ID));
        self::assertSame(str_repeat('A', 2048), $this->keysOf(['n' => str_repeat('A', 2048)] + $key)['n'] ?? null);
        self::assertSame(str_repeat('k', 255), $this->keysOf(['kid' => str_repeat('k', 255)] + $key, str_repeat('k', 255))['kid'] ?? null);
    }

    #[DataProvider('unusableSets')]
    public function testASetWithoutAnyUsableKeyIsNotServed(string $body): void
    {
        $this->apple->answers[FakeApple::KEYS] = FakeApple::json($body);

        $this->expectExceptionObject(KeysUnavailable::unusable());
        $this->keys()->find(FakeApple::SIGNING_KEY_ID);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unusableSets(): iterable
    {
        yield 'no keys' => ['{}'];
        yield 'keys that are not a list' => ['{"keys":"none"}'];
        yield 'an empty list' => ['{"keys":[]}'];
        yield 'only an elliptic key' => ['{"keys":[{"kty":"EC","use":"sig","kid":"a","n":"AQAB","e":"AQAB"}]}'];
    }

    #[DataProvider('heldStates')]
    public function testWhatThePoolHoldsIsReadWithCare(mixed $held, int $requests): void
    {
        $item = $this->pool->getItem(AppleKeys::CACHE_KEY);
        $this->pool->save($item->set($held));

        self::assertNotNull($this->keys()->find(FakeApple::SIGNING_KEY_ID));
        self::assertCount($requests, $this->apple->requestsTo(FakeApple::KEYS));
    }

    /**
     * @return iterable<string, array{mixed, int}>
     */
    public static function heldStates(): iterable
    {
        $keys = [FakeApple::SIGNING_KEY_ID => FakeApple::jwks()['keys'][0]];

        yield 'not an array' => ['keys', 1];
        yield 'no retry' => [['keys' => $keys, 'fetched_at' => FakeApple::NOW], 1];
        yield 'a retry that is not a number' => [['keys' => $keys, 'fetched_at' => FakeApple::NOW, 'retry_at' => '0'], 1];
        yield 'a time that is not a number' => [['keys' => $keys, 'fetched_at' => (string) FakeApple::NOW, 'retry_at' => 0], 1];
        yield 'keys that are not a list' => [['keys' => 'none', 'fetched_at' => FakeApple::NOW, 'retry_at' => 0], 1];
        yield 'no usable key' => [['keys' => [['kty' => 'EC']], 'fetched_at' => FakeApple::NOW, 'retry_at' => 0], 1];
        yield 'a usable set' => [['keys' => $keys, 'fetched_at' => FakeApple::NOW, 'retry_at' => 0], 0];
    }

    private function keys(): AppleKeys
    {
        return new AppleKeys($this->apple->transport(), $this->pool, $this->clock, $this->logger);
    }

    /**
     * @param array<string, mixed> $key
     *
     * @return array<string, string>|null
     */
    private function keysOf(array $key, string $kid = FakeApple::SIGNING_KEY_ID): ?array
    {
        $apple = new FakeApple();
        $apple->answers[FakeApple::KEYS] = FakeApple::json(json_encode(['keys' => [$key]], \JSON_THROW_ON_ERROR));

        return new AppleKeys($apple->transport(), new ArrayAdapter(), $this->clock)->find($kid);
    }
}
