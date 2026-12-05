<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Tests\Unit;

use DateTimeImmutable;
use LogicException;
use Phil\SecretsRotation\Exception\InvalidKeyRing;
use Phil\SecretsRotation\Key;
use Phil\SecretsRotation\KeyState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Key::class)]
#[CoversClass(InvalidKeyRing::class)]
final class KeyTest extends TestCase
{
    private const string MATERIAL = 'a-material-of-sixteen-or-more-bytes';

    public function testAPendingKeyNeitherSignsNorVerifies(): void
    {
        $at = self::at('10:00');
        $key = Key::pending(3, self::MATERIAL, $at);

        self::assertSame(3, $key->version);
        self::assertSame(KeyState::Pending, $key->state);
        self::assertSame(self::MATERIAL, $key->material());
        self::assertSame($at, $key->createdAt);
        self::assertNull($key->stagedAt);
        self::assertNull($key->promotedAt);
        self::assertNull($key->demotedAt);
        self::assertNull($key->compromisedAt);
        self::assertFalse($key->verifies());
        self::assertFalse($key->isCompromised());
        self::assertSame($at, $key->since());
    }

    public function testAKeyGoesThroughItsStates(): void
    {
        $key = Key::pending(1, self::MATERIAL, self::at('10:00'));

        $staged = $key->staged(self::at('11:00'));
        self::assertSame(KeyState::Staged, $staged->state);
        self::assertEquals(self::at('11:00'), $staged->stagedAt);
        self::assertEquals(self::at('11:00'), $staged->since());
        self::assertTrue($staged->verifies());
        self::assertSame(self::MATERIAL, $staged->material());

        $current = $staged->promoted(self::at('12:00'));
        self::assertSame(KeyState::Current, $current->state);
        self::assertEquals(self::at('11:00'), $current->stagedAt);
        self::assertEquals(self::at('12:00'), $current->promotedAt);
        self::assertEquals(self::at('12:00'), $current->since());
        self::assertEquals(self::at('10:00'), $current->createdAt);
        self::assertSame(self::MATERIAL, $current->material());

        $previous = $current->demoted(self::at('13:00'));
        self::assertSame(KeyState::Previous, $previous->state);
        self::assertEquals(self::at('12:00'), $previous->promotedAt);
        self::assertEquals(self::at('13:00'), $previous->demotedAt);
        self::assertEquals(self::at('13:00'), $previous->since());
        self::assertTrue($previous->verifies());
        self::assertSame(self::MATERIAL, $previous->material());
        self::assertSame(1, $previous->version);
    }

    public function testACurrentKeyIsStagedAndPromotedWhenItIsCreated(): void
    {
        $key = Key::current(1, self::MATERIAL, self::at('10:00'));

        self::assertSame(KeyState::Current, $key->state);
        self::assertEquals(self::at('10:00'), $key->stagedAt);
        self::assertEquals(self::at('10:00'), $key->promotedAt);
        self::assertTrue($key->verifies());
    }

    public function testACompromisedCurrentKeyIsDemotedAndNeverVerifiesAgain(): void
    {
        $key = Key::current(4, self::MATERIAL, self::at('10:00'))->compromised(self::at('12:00'));

        self::assertSame(KeyState::Previous, $key->state);
        self::assertSame(4, $key->version);
        self::assertSame(self::MATERIAL, $key->material());
        self::assertEquals(self::at('12:00'), $key->demotedAt);
        self::assertEquals(self::at('12:00'), $key->compromisedAt);
        self::assertTrue($key->isCompromised());
        self::assertFalse($key->verifies());
    }

    public function testACompromisedPreviousKeyKeepsItsDemotionAndItsFirstCompromise(): void
    {
        $previous = Key::current(2, self::MATERIAL, self::at('10:00'))->demoted(self::at('11:00'));
        $key = $previous->compromised(self::at('12:00'))->compromised(self::at('13:00'));

        self::assertEquals(self::at('11:00'), $key->demotedAt);
        self::assertEquals(self::at('12:00'), $key->compromisedAt);
        self::assertEquals(self::at('10:00'), $key->promotedAt);
        self::assertEquals(self::at('10:00'), $key->stagedAt);
        self::assertEquals(self::at('10:00'), $key->createdAt);
        self::assertSame(2, $key->version);
        self::assertSame(self::MATERIAL, $key->material());
        self::assertEquals(self::at('12:00'), $key->demoted(self::at('14:00'))->compromisedAt);
    }

    public function testTheMomentsMayCoincide(): void
    {
        $at = self::at('10:00');
        $key = new Key(1, KeyState::Previous, self::MATERIAL, $at, $at, $at, $at, $at);

        self::assertTrue($key->isCompromised());
    }

    public function testTheVersionStartsAtOne(): void
    {
        $this->expectException(InvalidKeyRing::class);
        $this->expectExceptionMessageIs('A key version is at least 1; got 0.');

        Key::pending(0, self::MATERIAL, self::at('10:00'));
    }

    #[DataProvider('materialLengths')]
    public function testTheMaterialHolds16To1024Bytes(int $length, bool $accepted): void
    {
        if (!$accepted) {
            $this->expectException(InvalidKeyRing::class);
            $this->expectExceptionMessageIs(\sprintf('The material of key 1 holds %d bytes; a key holds 16 to 1024.', $length));
        }

        self::assertSame($length, \strlen(Key::pending(1, str_repeat('k', $length), self::at('10:00'))->material()));
    }

    /**
     * @return iterable<string, array{int, bool}>
     */
    public static function materialLengths(): iterable
    {
        yield '15 bytes' => [15, false];
        yield '16 bytes' => [16, true];
        yield '1024 bytes' => [1024, true];
        yield '1025 bytes' => [1025, false];
    }

    /**
     * @param array{?string, ?string, ?string} $moments
     */
    #[DataProvider('mismatchedMoments')]
    public function testTheMomentsMatchTheState(KeyState $state, array $moments): void
    {
        $this->expectException(InvalidKeyRing::class);
        $this->expectExceptionMessageIs(\sprintf('Key 1 is %s but its stage, promotion and demotion moments do not match that state.', $state->value));

        new Key(1, $state, self::MATERIAL, self::at('09:00'), ...array_map(static fn (?string $time): ?DateTimeImmutable => null === $time ? null : self::at($time), $moments));
    }

    /**
     * @return iterable<string, array{KeyState, array{?string, ?string, ?string}}>
     */
    public static function mismatchedMoments(): iterable
    {
        yield 'a pending key staged' => [KeyState::Pending, ['10:00', null, null]];
        yield 'a pending key promoted' => [KeyState::Pending, [null, '10:00', null]];
        yield 'a pending key demoted' => [KeyState::Pending, [null, null, '10:00']];
        yield 'a staged key not staged' => [KeyState::Staged, [null, null, null]];
        yield 'a staged key promoted' => [KeyState::Staged, ['10:00', '11:00', null]];
        yield 'a current key not promoted' => [KeyState::Current, ['10:00', null, null]];
        yield 'a current key not staged' => [KeyState::Current, [null, '10:00', null]];
        yield 'a current key demoted' => [KeyState::Current, ['10:00', '11:00', '12:00']];
        yield 'a previous key not demoted' => [KeyState::Previous, ['10:00', '11:00', null]];
    }

    public function testOnlyAPreviousKeyIsCompromised(): void
    {
        $this->expectException(InvalidKeyRing::class);
        $this->expectExceptionMessageIs('Key 1 is compromised but current; a compromised key is only ever a previous one.');

        new Key(1, KeyState::Current, self::MATERIAL, self::at('09:00'), self::at('09:00'), self::at('09:00'), null, self::at('10:00'));
    }

    /**
     * @param array{string, string, string, string} $moments
     */
    #[DataProvider('backwardMoments')]
    public function testTheMomentsNeverGoBackInTime(array $moments): void
    {
        $this->expectException(InvalidKeyRing::class);
        $this->expectExceptionMessageIs('The moments of key 1 go back in time.');

        new Key(1, KeyState::Previous, self::MATERIAL, ...array_map(self::at(...), $moments));
    }

    /**
     * @return iterable<string, array{array{string, string, string, string}}>
     */
    public static function backwardMoments(): iterable
    {
        yield 'staged before created' => [['10:00', '09:00', '11:00', '12:00']];
        yield 'promoted before staged' => [['10:00', '11:00', '10:30', '12:00']];
        yield 'demoted before promoted' => [['10:00', '11:00', '12:00', '11:30']];
    }

    public function testAKeyIsNotCompromisedBeforeItIsCreated(): void
    {
        $this->expectException(InvalidKeyRing::class);
        $this->expectExceptionMessageIs('Key 1 is compromised before it was created.');

        new Key(1, KeyState::Previous, self::MATERIAL, self::at('10:00'), self::at('10:00'), self::at('10:00'), self::at('10:00'), self::at('09:59'));
    }

    public function testTheMaterialIsHiddenFromADump(): void
    {
        $key = Key::current(7, self::MATERIAL, self::at('10:00'));

        $dump = print_r($key, true);
        self::assertStringNotContainsString(self::MATERIAL, $dump);
        self::assertStringContainsString('*** hidden ***', $dump);
        self::assertSame(['version', 'state', 'material', 'createdAt', 'stagedAt', 'promotedAt', 'demotedAt', 'compromisedAt'], array_keys($key->__debugInfo()));
        self::assertSame(7, $key->__debugInfo()['version']);
        self::assertSame(KeyState::Current, $key->__debugInfo()['state']);
        self::assertSame($key->createdAt, $key->__debugInfo()['createdAt']);
        self::assertSame($key->stagedAt, $key->__debugInfo()['stagedAt']);
        self::assertSame($key->promotedAt, $key->__debugInfo()['promotedAt']);
        self::assertNull($key->__debugInfo()['demotedAt']);
        self::assertNull($key->__debugInfo()['compromisedAt']);
    }

    public function testAKeyRefusesPhpSerialization(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIs('A key is not serialized by PHP: a store writes it through KeyRingDocument.');

        serialize(Key::current(1, self::MATERIAL, self::at('10:00')));
    }

    public function testAKeyRefusesPhpUnserialization(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIs('A key is not unserialized by PHP: a store reads it through KeyRingDocument.');

        Key::current(1, self::MATERIAL, self::at('10:00'))->__unserialize([]);
    }

    public static function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-04T'.$time.':00+00:00');
    }
}
