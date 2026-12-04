<?php

declare(strict_types=1);

namespace Phil\QrAttendance\Tests\Unit\Ticket;

use Phil\QrAttendance\Exception\InvalidQrAttendance;
use Phil\QrAttendance\Ticket\SigningKey;
use Phil\QrAttendance\Ticket\VerifyingKey;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SigningKey::class)]
#[CoversClass(VerifyingKey::class)]
final class KeysTest extends TestCase
{
    public function testAGeneratedKeySignsWhatItsVerifyingKeyChecks(): void
    {
        $key = SigningKey::generate('k1');
        $verifying = $key->verifyingKey();
        $signature = $key->sign('message');

        self::assertSame('k1', $key->id->value);
        self::assertSame('k1', $verifying->id->value);
        self::assertSame(\SODIUM_CRYPTO_SIGN_BYTES, \strlen($signature));
        self::assertTrue($verifying->verifies('message', $signature));
        self::assertFalse($verifying->verifies('massage', $signature));
        self::assertFalse(SigningKey::generate('k1')->verifyingKey()->verifies('message', $signature));
    }

    public function testASignatureOfTheWrongLengthIsRefusedWithoutAnError(): void
    {
        $key = SigningKey::generate('k1');
        $signature = $key->sign('message');

        self::assertFalse($key->verifyingKey()->verifies('message', substr($signature, 0, 63)));
        self::assertFalse($key->verifyingKey()->verifies('message', $signature."\0"));
        self::assertFalse($key->verifyingKey()->verifies('message', ''));
    }

    public function testKeysTravelInBase64(): void
    {
        $key = SigningKey::generate('k1');
        $copy = SigningKey::fromBase64('k2', $key->toBase64());
        $verifying = VerifyingKey::fromBase64('k2', $key->verifyingKey()->toBase64());

        self::assertSame('k2', $copy->id->value);
        self::assertSame($key->toBase64(), $copy->toBase64());
        self::assertSame($key->verifyingKey()->publicKey, $verifying->publicKey);
        self::assertSame(86, \strlen($key->toBase64()));
        self::assertSame(43, \strlen($verifying->toBase64()));
        self::assertTrue($verifying->verifies('m', $copy->sign('m')));
    }

    public function testAKeyIsReadFromItsBytes(): void
    {
        $pair = sodium_crypto_sign_keypair();
        $key = SigningKey::fromSecretKey('k1', sodium_crypto_sign_secretkey($pair));

        self::assertSame(sodium_crypto_sign_publickey($pair), $key->verifyingKey()->publicKey);
        self::assertSame(sodium_crypto_sign_publickey($pair), VerifyingKey::of('k1', sodium_crypto_sign_publickey($pair))->publicKey);
    }

    public function testTheSecretStaysOutOfADump(): void
    {
        $key = SigningKey::generate('k1');

        self::assertSame(['id' => 'k1'], $key->__debugInfo());
        self::assertStringNotContainsString($key->toBase64(), print_r($key, true));
    }

    public function testRefusesASecretKeyOfTheWrongLength(): void
    {
        $this->expectException(InvalidQrAttendance::class);
        $this->expectExceptionMessageIs('An Ed25519 secret key is 64 bytes.');

        SigningKey::fromSecretKey('k1', str_repeat("\0", 63));
    }

    public function testRefusesASecretKeyNotInBase64(): void
    {
        $this->expectException(InvalidQrAttendance::class);
        $this->expectExceptionMessageIs('An Ed25519 secret key is written in URL-safe base64 without padding.');

        SigningKey::fromBase64('k1', 'not base64!');
    }

    public function testRefusesAPublicKeyOfTheWrongLength(): void
    {
        $this->expectException(InvalidQrAttendance::class);
        $this->expectExceptionMessageIs('An Ed25519 public key is 32 bytes.');

        VerifyingKey::of('k1', str_repeat("\0", 33));
    }

    public function testRefusesAPublicKeyNotInBase64(): void
    {
        $this->expectException(InvalidQrAttendance::class);
        $this->expectExceptionMessageIs('An Ed25519 public key is written in URL-safe base64 without padding.');

        VerifyingKey::fromBase64('k1', 'not base64!');
    }

    public function testRefusesAnInvalidName(): void
    {
        $this->expectException(InvalidQrAttendance::class);

        SigningKey::generate('K1');
    }
}
