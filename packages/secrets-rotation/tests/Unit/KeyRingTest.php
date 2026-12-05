<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Tests\Unit;

use LogicException;
use Phil\SecretsRotation\Exception\InvalidKeyRing;
use Phil\SecretsRotation\Key;
use Phil\SecretsRotation\KeyRing;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(KeyRing::class)]
final class KeyRingTest extends TestCase
{
    public function testAKeyRingOrdersItsKeysCurrentStagedPreviousFromTheNewestThenPending(): void
    {
        $ring = new KeyRing('app', 4, [self::previous(1), self::staged(5), self::previous(3), self::current(4), self::previous(2)]);

        self::assertSame([4, 5, 3, 2, 1], self::versions($ring->keys()));
        self::assertSame(4, $ring->current()->version);
        self::assertSame(5, $ring->staged()?->version);
        self::assertNull($ring->pending());
        self::assertSame(5, $ring->inFlight()?->version);
        self::assertSame([3, 2, 1], self::versions($ring->previous()));
        self::assertSame('app', $ring->secret);
        self::assertSame(4, $ring->revision);
    }

    public function testAPendingKeyComesLastAndIsTheRotationInFlight(): void
    {
        $ring = new KeyRing('app', 1, [self::pending(3), self::current(2), self::previous(1)]);

        self::assertSame([2, 1, 3], self::versions($ring->keys()));
        self::assertNull($ring->staged());
        self::assertSame(3, $ring->pending()?->version);
        self::assertSame(3, $ring->inFlight()?->version);
    }

    public function testARingWithoutRotationHasNothingInFlight(): void
    {
        $ring = KeyRing::initial('app', self::current(1));

        self::assertNull($ring->inFlight());
        self::assertSame([], $ring->previous());
        self::assertSame(1, $ring->revision);
        self::assertSame(2, $ring->nextVersion);
    }

    public function testTheVerifyingKeysLeaveOutThePendingAndTheCompromisedOnes(): void
    {
        $compromised = self::current(2)->compromised(KeyTest::at('12:00'));
        $ring = new KeyRing('app', 1, [self::previous(1), $compromised, self::current(3), self::pending(4)]);

        self::assertSame([3, 1], self::versions($ring->verifying()));
        self::assertSame([self::material(3), self::material(1)], $ring->materials());
        self::assertSame([3, 2, 1], self::versions($ring->lookupKeys()));
        self::assertSame([2], self::versions($ring->compromised()));
    }

    public function testAStagedKeyVerifiesBeforeThePreviousOnes(): void
    {
        $ring = new KeyRing('app', 1, [self::previous(1), self::current(2), self::staged(3)]);

        self::assertSame([self::material(2), self::material(3), self::material(1)], $ring->materials());
        self::assertSame([2, 3, 1], self::versions($ring->lookupKeys()));
    }

    public function testAKeyIsFoundByItsVersion(): void
    {
        $ring = new KeyRing('app', 1, [self::previous(1), self::current(2)]);

        self::assertSame(1, $ring->get(1)?->version);
        self::assertSame(2, $ring->get(2)?->version);
        self::assertNull($ring->get(3));
    }

    public function testTheNextVersionNeverGoesBack(): void
    {
        self::assertSame(3, new KeyRing('app', 1, [self::previous(1), self::current(2)])->nextVersion);
        self::assertSame(9, new KeyRing('app', 1, [self::current(2)], 9)->nextVersion);
        self::assertSame(3, new KeyRing('app', 1, [self::current(2)], 3)->nextVersion);
        self::assertSame(3, new KeyRing('app', 1, [self::current(2)], 0)->nextVersion);
        self::assertSame(2, new KeyRing('app', 1, [self::current(1)])->nextVersion);

        $ring = new KeyRing('app', 1, [self::previous(1), self::current(2)])->with([self::current(2)]);

        self::assertSame(2, $ring->revision);
        self::assertSame(3, $ring->nextVersion);
        self::assertSame([2], self::versions($ring->keys()));
        self::assertSame('app', $ring->secret);
    }

    public function testThirtyTwoKeysAtMost(): void
    {
        $keys = [self::current(32)];

        for ($version = 1; $version < 32; ++$version) {
            $keys[] = self::previous($version);
        }

        self::assertCount(32, new KeyRing('app', 1, $keys)->keys());

        $this->expectException(InvalidKeyRing::class);
        $this->expectExceptionMessageIs('The key ring of secret "app" holds 33 keys; a ring holds 1 to 32.');

        new KeyRing('app', 1, [...$keys, self::pending(33)]);
    }

    public function testOneKeyAtLeast(): void
    {
        $this->expectException(InvalidKeyRing::class);
        $this->expectExceptionMessageIs('The key ring of secret "app" holds 0 keys; a ring holds 1 to 32.');

        new KeyRing('app', 1, []);
    }

    public function testTheRingBelongsToASecretName(): void
    {
        $this->expectException(InvalidKeyRing::class);
        $this->expectExceptionMessageIs('A key ring belongs to a secret name; got "../app".');

        new KeyRing('../app', 1, [self::current(1)]);
    }

    public function testTheRevisionStartsAtOne(): void
    {
        $this->expectException(InvalidKeyRing::class);
        $this->expectExceptionMessageIs('The revision of a key ring is at least 1; got 0.');

        new KeyRing('app', 0, [self::current(1)]);
    }

    public function testAVersionIsHeldOnce(): void
    {
        $this->expectException(InvalidKeyRing::class);
        $this->expectExceptionMessageIs('The key ring of secret "app" holds version 1 twice.');

        new KeyRing('app', 1, [self::current(1), self::previous(1)]);
    }

    public function testOneCurrentKeyExactly(): void
    {
        $this->expectException(InvalidKeyRing::class);
        $this->expectExceptionMessageIs('The key ring of secret "app" holds 2 current keys; it holds exactly one.');

        new KeyRing('app', 1, [self::current(1), self::current(2)]);
    }

    public function testACurrentKeyAlways(): void
    {
        $this->expectException(InvalidKeyRing::class);
        $this->expectExceptionMessageIs('The key ring of secret "app" holds 0 current keys; it holds exactly one.');

        new KeyRing('app', 1, [self::previous(1)]);
    }

    public function testOneRotationInFlightAtMost(): void
    {
        $this->expectException(InvalidKeyRing::class);
        $this->expectExceptionMessageIs('The key ring of secret "app" holds more than one rotation in flight.');

        new KeyRing('app', 1, [self::current(1), self::staged(2), self::pending(3)]);
    }

    public function testTwoPendingKeysAreTwoRotations(): void
    {
        $this->expectException(InvalidKeyRing::class);

        new KeyRing('app', 1, [self::current(1), self::pending(2), self::pending(3)]);
    }

    public function testAKeyRingRefusesPhpSerialization(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIs('A key ring is not serialized by PHP: a store writes it through KeyRingDocument.');

        serialize(KeyRing::initial('app', self::current(1)));
    }

    public function testAKeyRingRefusesPhpUnserialization(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIs('A key ring is not unserialized by PHP: a store reads it through KeyRingDocument.');

        KeyRing::initial('app', self::current(1))->__unserialize([]);
    }

    public static function material(int $version): string
    {
        return str_pad('material-'.$version, 32, '.');
    }

    public static function current(int $version): Key
    {
        return Key::current($version, self::material($version), KeyTest::at('10:00'));
    }

    public static function previous(int $version): Key
    {
        return self::current($version)->demoted(KeyTest::at('11:00'));
    }

    public static function staged(int $version): Key
    {
        return self::pending($version)->staged(KeyTest::at('10:30'));
    }

    public static function pending(int $version): Key
    {
        return Key::pending($version, self::material($version), KeyTest::at('10:00'));
    }

    /**
     * @param list<Key> $keys
     *
     * @return list<int>
     */
    public static function versions(array $keys): array
    {
        return array_map(static fn (Key $key): int => $key->version, $keys);
    }
}
