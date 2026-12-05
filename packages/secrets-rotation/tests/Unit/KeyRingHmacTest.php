<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Tests\Unit;

use Phil\SecretsRotation\Exception\InvalidConfiguration;
use Phil\SecretsRotation\Key;
use Phil\SecretsRotation\KeyRing;
use Phil\SecretsRotation\KeyRingHmac;
use Phil\SecretsRotation\Tests\Fixtures\RecordingObserver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(KeyRingHmac::class)]
final class KeyRingHmacTest extends TestCase
{
    public function testItSignsUnderTheCurrentKey(): void
    {
        $hmac = new KeyRingHmac($this->ring());

        self::assertSame(hash_hmac('sha256', 'message', KeyRingTest::material(3)), $hmac->sign('message'));
    }

    public function testItVerifiesUnderEveryVerifyingKeyAndTellsThePreviousOnes(): void
    {
        $observer = new RecordingObserver();
        $hmac = new KeyRingHmac($this->ring(), 'sha256', $observer);

        self::assertTrue($hmac->verify('message', hash_hmac('sha256', 'message', KeyRingTest::material(3))));
        self::assertTrue($hmac->verify('message', hash_hmac('sha256', 'message', KeyRingTest::material(4))));
        self::assertSame([], $observer->seen);

        self::assertTrue($hmac->verify('message', hash_hmac('sha256', 'message', KeyRingTest::material(1))));
        self::assertSame([['app', 1]], $observer->seen);
    }

    public function testAPreviousKeyVerifiesWithoutObserver(): void
    {
        self::assertTrue(new KeyRingHmac(self::ring())->verify('message', hash_hmac('sha256', 'message', KeyRingTest::material(1))));
    }

    public function testItRefusesWhatNoVerifyingKeySigned(): void
    {
        $observer = new RecordingObserver();
        $hmac = new KeyRingHmac($this->ring(), observer: $observer);

        self::assertFalse($hmac->verify('message', hash_hmac('sha256', 'message', KeyRingTest::material(2))), 'compromised');
        $pending = new KeyRingHmac(new KeyRing('app', 1, [KeyRingTest::current(3), KeyRingTest::pending(5)]));
        self::assertFalse($pending->verify('message', hash_hmac('sha256', 'message', KeyRingTest::material(5))), 'pending');
        self::assertSame([hash_hmac('sha256', 'm', KeyRingTest::material(3))], $pending->lookupHashes('m'));
        self::assertFalse($hmac->verify('other', hash_hmac('sha256', 'message', KeyRingTest::material(3))));
        self::assertFalse($hmac->verify('message', ''));
        self::assertSame([], $observer->seen);
    }

    public function testTheFirstAgreeingKeyIsTheOneTold(): void
    {
        $observer = new RecordingObserver();
        $twin = KeyRingTest::current(1)->demoted(KeyTest::at('11:00'));
        $ring = new KeyRing('app', 1, [KeyRingTest::current(3), $twin, new Key(2, $twin->state, $twin->material(), $twin->createdAt, $twin->stagedAt, $twin->promotedAt, $twin->demotedAt)]);
        $hmac = new KeyRingHmac($ring, observer: $observer);

        self::assertTrue($hmac->verify('message', hash_hmac('sha256', 'message', KeyRingTest::material(1))));
        self::assertSame([['app', 2]], $observer->seen);
    }

    public function testTheLookupHashesCoverEveryKeyButThePendingOne(): void
    {
        $hmac = new KeyRingHmac($this->ring(), 'sha512');

        self::assertSame(
            array_map(static fn (int $version): string => hash_hmac('sha512', 'pseudo', KeyRingTest::material($version)), [3, 4, 2, 1]),
            $hmac->lookupHashes('pseudo'),
        );
        self::assertSame(hash_hmac('sha512', 'pseudo', KeyRingTest::material(3)), $hmac->sign('pseudo'));
    }

    #[DataProvider('algorithms')]
    public function testOnlyStrongAlgorithmsAreTaken(string $algorithm, bool $accepted): void
    {
        if (!$accepted) {
            $this->expectException(InvalidConfiguration::class);
            $this->expectExceptionMessageIs(\sprintf('An HMAC of a key ring takes sha256, sha384, sha512, sha512/256, sha3-256, sha3-384, sha3-512; got "%s".', $algorithm));
        }

        self::assertSame(hash_hmac($algorithm, 'm', KeyRingTest::material(3)), new KeyRingHmac($this->ring(), $algorithm)->sign('m'));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function algorithms(): iterable
    {
        foreach (KeyRingHmac::ALGORITHMS as $algorithm) {
            yield $algorithm => [$algorithm, true];
        }

        yield 'md5' => ['md5', false];
        yield 'sha1' => ['sha1', false];
        yield 'SHA256' => ['SHA256', false];
    }

    /**
     * Current 3, staged 4, previous 2 compromised and 1.
     */
    private function ring(): KeyRing
    {
        return new KeyRing('app', 1, [
            KeyRingTest::current(3),
            KeyRingTest::staged(4),
            KeyRingTest::current(2)->compromised(KeyTest::at('12:00')),
            KeyRingTest::previous(1),
        ]);
    }
}
