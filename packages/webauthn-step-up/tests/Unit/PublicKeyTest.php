<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Tests\Unit;

use Phil\WebauthnStepUp\Algorithm;
use Phil\WebauthnStepUp\Exception\MalformedInput;
use Phil\WebauthnStepUp\Internal\Cbor;
use Phil\WebauthnStepUp\PublicKey;
use Phil\WebauthnStepUp\Tests\Support\Authenticator;
use Phil\WebauthnStepUp\Tests\Support\CborWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PublicKey::class)]
final class PublicKeyTest extends TestCase
{
    /**
     * @return iterable<string, array{Algorithm}>
     */
    public static function algorithms(): iterable
    {
        foreach (Algorithm::cases() as $algorithm) {
            yield $algorithm->name => [$algorithm];
        }
    }

    #[DataProvider('algorithms')]
    public function testAKeyReadFromCoseOrSpkiVerifiesItsSignatures(Algorithm $algorithm): void
    {
        $authenticator = new Authenticator($algorithm);
        $signature = $authenticator->sign('input');

        foreach ([PublicKey::fromCose($authenticator->cose()), PublicKey::fromSpki($authenticator->spki())] as $key) {
            self::assertSame($algorithm, $key->algorithm);
            self::assertTrue($key->verify('input', $signature));
            self::assertFalse($key->verify('other input', $signature));
            self::assertFalse($key->verify('input', $signature.'x'));
            self::assertFalse($key->verify('input', ''));
        }
    }

    public function testAnRsaKeyWithLeadingZerosIsRead(): void
    {
        $authenticator = new Authenticator(Algorithm::RS256);
        $map = Cbor::decode($authenticator->cose());
        self::assertIsArray($map);
        /** @var array{-1: string, -2: string} $map */
        $cose = CborWriter::map([1 => 3, 3 => -257, -1 => CborWriter::bytes("\x00".$map[-1]), -2 => CborWriter::bytes("\x00\x00".$map[-2])]);

        self::assertTrue(PublicKey::fromCose($cose)->verify('input', $authenticator->sign('input')));
    }

    public function testASmallRsaExponentIsWrittenWithoutASignByte(): void
    {
        $authenticator = new Authenticator(Algorithm::RS256);
        /** @var array{-1: string} $map */
        $map = Cbor::decode($authenticator->cose());
        $cose = CborWriter::map([1 => 3, 3 => -257, -1 => CborWriter::bytes($map[-1]), -2 => CborWriter::bytes("\x03")]);

        self::assertSame(Algorithm::RS256, PublicKey::fromCose($cose)->algorithm);
        self::assertFalse(PublicKey::fromCose($cose)->verify('input', $authenticator->sign('input')));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function badCose(): iterable
    {
        $x = CborWriter::bytes(str_repeat("\x01", 32));
        $rsaModulus = CborWriter::bytes("\xC1".str_repeat("\x01", 255));

        yield 'too long' => [str_repeat("\x00", PublicKey::MAX_LENGTH + 1), 'too long'];
        yield 'not a map' => ["\x01", 'is a map'];
        yield 'no key type' => [CborWriter::map([3 => -7]), 'ES256, RS256 or EdDSA'];
        yield 'an unknown algorithm' => [CborWriter::map([1 => 2, 3 => -35]), 'ES256, RS256 or EdDSA'];
        yield 'an algorithm that is text' => [CborWriter::map([1 => 2, 3 => CborWriter::text('ES256')]), 'ES256, RS256 or EdDSA'];
        yield 'a key type that does not match' => [CborWriter::map([1 => 3, 3 => -7]), 'ES256, RS256 or EdDSA'];
        yield 'an EC2 key on P-384' => [CborWriter::map([1 => 2, 3 => -7, -1 => 2, -2 => $x, -3 => $x]), 'P-256'];
        yield 'an EC2 key without y' => [CborWriter::map([1 => 2, 3 => -7, -1 => 1, -2 => $x]), 'member -3'];
        yield 'an EC2 key with an empty x' => [CborWriter::map([1 => 2, 3 => -7, -1 => 1, -2 => CborWriter::bytes(''), -3 => $x]), 'member -2'];
        yield 'an EC2 key with an integer x' => [CborWriter::map([1 => 2, 3 => -7, -1 => 1, -2 => 5, -3 => $x]), 'member -2'];
        yield 'an EC2 key with a short x' => [CborWriter::map([1 => 2, 3 => -7, -1 => 1, -2 => CborWriter::bytes('x'), -3 => $x]), '32 bytes'];
        yield 'an EC2 key with a short y' => [CborWriter::map([1 => 2, 3 => -7, -1 => 1, -2 => $x, -3 => CborWriter::bytes('y')]), '32 bytes'];
        yield 'a point off the curve' => [CborWriter::map([1 => 2, 3 => -7, -1 => 1, -2 => $x, -3 => $x]), 'OpenSSL'];
        yield 'an OKP key on X25519' => [CborWriter::map([1 => 1, 3 => -8, -1 => 4, -2 => $x]), 'Ed25519'];
        yield 'an OKP key of 31 bytes' => [CborWriter::map([1 => 1, 3 => -8, -1 => 6, -2 => CborWriter::bytes(str_repeat("\x01", 31))]), '32 bytes'];
        yield 'an RSA key of 2040 bits' => [CborWriter::map([1 => 3, 3 => -257, -1 => CborWriter::bytes(str_repeat("\xC1", 255)), -2 => CborWriter::bytes("\x01\x00\x01")]), 'at least 2048'];
        yield 'an RSA key without exponent' => [CborWriter::map([1 => 3, 3 => -257, -1 => $rsaModulus, -2 => CborWriter::bytes("\x00")]), 'at least 2048'];
        yield 'an RSA exponent of 72 bits' => [CborWriter::map([1 => 3, 3 => -257, -1 => $rsaModulus, -2 => CborWriter::bytes(str_repeat("\x01", 9))]), 'at least 2048'];
    }

    #[DataProvider('badCose')]
    public function testACoseKeyOutsideTheThreeAlgorithmsIsRefused(string $cose, string $why): void
    {
        $this->expectException(MalformedInput::class);
        $this->expectExceptionMessageIsOrContains($why);

        PublicKey::fromCose($cose);
    }

    public function testAnRsaExponentOf64BitsIsRead(): void
    {
        $modulus = CborWriter::bytes("\xC1".str_repeat("\x01", 254)."\x03");

        self::assertSame(Algorithm::RS256, PublicKey::fromCose(CborWriter::map([1 => 3, 3 => -257, -1 => $modulus, -2 => CborWriter::bytes(str_repeat("\x01", 8))]))->algorithm);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function badSpki(): iterable
    {
        $ec = new Authenticator(Algorithm::ES256)->spki();
        $p384 = openssl_pkey_new(['private_key_type' => \OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1']);
        self::assertNotFalse($p384);
        $details = openssl_pkey_get_details($p384);
        self::assertIsArray($details);
        $p384Der = Authenticator::der($details['key']);

        yield 'too long' => [str_repeat("\x00", PublicKey::MAX_LENGTH + 1), 'too long'];
        yield 'nothing' => ['', 'OpenSSL'];
        yield 'garbage' => ['garbage', 'OpenSSL'];
        yield 'an Ed25519 key cut short' => [substr(new Authenticator(Algorithm::EdDSA)->spki(), 0, 43), 'OpenSSL'];
        yield 'a P-256 point off the curve' => [substr($ec, 0, 27).str_repeat("\x01", 64), 'OpenSSL'];
        yield 'a P-384 key' => [$p384Der, 'Ed25519, P-256 or RSA'];
    }

    #[DataProvider('badSpki')]
    public function testAnSpkiOutsideTheThreeAlgorithmsIsRefused(string $der, string $why): void
    {
        $this->expectException(MalformedInput::class);
        $this->expectExceptionMessageIsOrContains($why);

        PublicKey::fromSpki($der);
    }

    public function testASmallRsaSpkiIsRefused(): void
    {
        $key = openssl_pkey_new(['private_key_type' => \OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 1024]);
        self::assertNotFalse($key);
        $details = openssl_pkey_get_details($key);
        self::assertIsArray($details);

        $this->expectException(MalformedInput::class);
        $this->expectExceptionMessageIsOrContains('at least 2048');

        PublicKey::fromSpki(Authenticator::der($details['key']));
    }

    public function testTheLongestKeysAreRead(): void
    {
        $key = openssl_pkey_new(['private_key_type' => \OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 4096]);
        self::assertNotFalse($key);
        $details = openssl_pkey_get_details($key);
        self::assertIsArray($details);
        $der = Authenticator::der($details['key']);
        /** @var array{rsa: array{n: string, e: string}} $details */
        $cose = CborWriter::map([1 => 3, 3 => -257, -1 => CborWriter::bytes($details['rsa']['n']), -2 => CborWriter::bytes($details['rsa']['e'])]);

        self::assertSame(Algorithm::RS256, PublicKey::fromSpki($der)->algorithm);
        self::assertSame(Algorithm::RS256, PublicKey::fromCose($cose)->algorithm);
    }

    public function testTheLengthLimitLetsTheLongestKeyBeRead(): void
    {
        try {
            PublicKey::fromSpki(str_repeat("\x00", PublicKey::MAX_LENGTH));
            self::fail('Zeros were read as a key.');
        } catch (MalformedInput $malformedInput) {
            self::assertStringContainsString('OpenSSL', $malformedInput->getMessage());
        }

        $this->expectException(MalformedInput::class);
        $this->expectExceptionMessageIsOrContains('followed by more bytes');

        PublicKey::fromCose(str_repeat("\x00", PublicKey::MAX_LENGTH));
    }

    public function testAnRsaExponentWithItsHighBitSetGetsASignByte(): void
    {
        /** @var array{-1: string} $map */
        $map = Cbor::decode(new Authenticator(Algorithm::RS256)->cose());
        $cose = CborWriter::map([1 => 3, 3 => -257, -1 => CborWriter::bytes($map[-1]), -2 => CborWriter::bytes("\x80\x01")]);

        self::assertSame(Algorithm::RS256, PublicKey::fromCose($cose)->algorithm);
    }

    public function testAP256SpkiWithABytePastItsEndGoesToOpenSsl(): void
    {
        $this->expectException(MalformedInput::class);
        $this->expectExceptionMessageIsOrContains('Ed25519, P-256 or RSA');

        PublicKey::fromSpki(new Authenticator(Algorithm::ES256)->spki()."\x00");
    }

    public function testTheLeadingZerosOfAModulusDoNotCountAsBits(): void
    {
        $this->expectException(MalformedInput::class);
        $this->expectExceptionMessageIsOrContains('at least 2048');

        PublicKey::fromCose(CborWriter::map([1 => 3, 3 => -257, -1 => CborWriter::bytes("\x00".str_repeat("\xC1", 255)), -2 => CborWriter::bytes("\x01\x00\x01")]));
    }
}
