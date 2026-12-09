<?php

declare(strict_types=1);

namespace Phil\Webauthn\Tests\Unit;

use Phil\Webauthn\Algorithm;
use Phil\Webauthn\AuthenticatorData;
use Phil\Webauthn\Cbor;
use Phil\Webauthn\ClientData;
use Phil\Webauthn\Exception\MalformedInput;
use Phil\Webauthn\Exception\VerificationFailed;
use Phil\Webauthn\PublicKey;
use Phil\Webauthn\Tests\Support\CborEncoder;
use Phil\Webauthn\Tests\Support\Device;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The readers of what an authenticator and a browser send, at their bounds: CBOR, COSE keys, authenticator data and
 * client data.
 */
#[CoversClass(Cbor::class)]
#[CoversClass(PublicKey::class)]
#[CoversClass(AuthenticatorData::class)]
#[CoversClass(ClientData::class)]
#[CoversClass(MalformedInput::class)]
#[CoversClass(VerificationFailed::class)]
final class ReadersTest extends TestCase
{
    public function testCborReadsWhatWebAuthnSends(): void
    {
        $value = ['fmt' => 'none', 1 => -7, 2 => [true, false, null, 23, 24, 255, 256, 65_536, 4_294_967_296], 'b' => CborEncoder::bytes("\x00\x01")];

        self::assertSame(['fmt' => 'none', 1 => -7, 2 => [true, false, null, 23, 24, 255, 256, 65_536, 4_294_967_296], 'b' => "\x00\x01"], Cbor::decode(CborEncoder::encode($value)));
        self::assertSame([[1, 2], 3], Cbor::decodeAt("\x82\x01\x02\x03", 0));
        self::assertSame([3, 4], Cbor::decodeAt("\x82\x01\x02\x03", 3));
        self::assertSame(-1, Cbor::decode("\x20"));
        self::assertSame(\PHP_INT_MIN, Cbor::decode("\x3B\x7F\xFF\xFF\xFF\xFF\xFF\xFF\xFF"));
    }

    #[DataProvider('malformedCbor')]
    public function testCborRefusesWhatItDoesNotRead(string $bytes, string $message): void
    {
        $this->expectException(MalformedInput::class);
        $this->expectExceptionMessageIsOrContains($message);

        Cbor::decode($bytes);
    }

    public function testCborAcceptsEightLevelsAnd1024Items(): void
    {
        self::assertSame([[[[[[[[1]]]]]]]], Cbor::decode(str_repeat("\x81", 8)."\x01"));
        self::assertCount(1023, (array) Cbor::decode("\x99\x03\xFF".str_repeat("\x01", 1023)));
        self::assertSame(['a' => 1], Cbor::decode("\xA1\x61a\x01"));
    }

    public function testCoseKeysOfTheThreeAlgorithms(): void
    {
        $authenticator = new Device();
        self::assertSame(Algorithm::ES256, PublicKey::fromCose($authenticator->coseKey())->algorithm);

        $ed = sodium_crypto_sign_publickey(sodium_crypto_sign_keypair());
        self::assertSame(Algorithm::EdDSA, PublicKey::fromCose(CborEncoder::encode([1 => 1, 3 => -8, -1 => 6, -2 => CborEncoder::bytes($ed)]))->algorithm);

        self::assertSame(Algorithm::RS256, $this->rsa(str_repeat("\xC1", 256), "\x01\x00\x01")->algorithm);
    }

    #[DataProvider('badCose')]
    public function testCoseKeysOutOfShapeAreRefused(string $cose, string $message): void
    {
        $this->expectException(MalformedInput::class);
        $this->expectExceptionMessageIsOrContains($message);

        PublicKey::fromCose($cose);
    }

    public function testAuthenticatorDataWithAndWithoutCredentialAndExtensions(): void
    {
        $authenticator = new Device();
        $plain = AuthenticatorData::parse($authenticator->authenticatorData(0x1D));

        self::assertSame(hash('sha256', 'example.com', true), $plain->rpIdHash);
        self::assertSame(0, $plain->signCount);
        self::assertTrue($plain->has(AuthenticatorData::USER_PRESENT));
        self::assertTrue($plain->has(AuthenticatorData::USER_VERIFIED));
        self::assertTrue($plain->has(AuthenticatorData::BACKUP_ELIGIBLE));
        self::assertTrue($plain->has(AuthenticatorData::BACKED_UP));
        self::assertFalse($plain->has(AuthenticatorData::ATTESTED_CREDENTIAL));
        self::assertNull($plain->credentialId);

        $authenticator->counter = 7;
        $attested = str_repeat("\x02", 16).pack('n', 3).'abc'.$authenticator->coseKey();
        $full = AuthenticatorData::parse($authenticator->authenticatorData(0xC1, $attested.CborEncoder::encode(['credProps' => true])));

        self::assertSame(7, $full->signCount);
        self::assertSame(str_repeat("\x02", 16), $full->aaguid);
        self::assertSame('abc', $full->credentialId);
        self::assertSame($authenticator->coseKey(), $full->coseKey);
        self::assertSame(0, AuthenticatorData::parse($authenticator->authenticatorData(0x01, ''))->flags & 0x40);
    }

    #[DataProvider('badAuthenticatorData')]
    public function testAuthenticatorDataOutOfShapeIsRefused(string $tail, int $flags, string $message): void
    {
        $this->expectException(MalformedInput::class);
        $this->expectExceptionMessageIsOrContains($message);

        AuthenticatorData::parse(str_repeat("\x00", 32).\chr($flags & 0xFF)."\x00\x00\x00\x00".$tail);
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function badAuthenticatorData(): iterable
    {
        yield 'cut credential' => [str_repeat("\x00", 17), 0x41, 'The attested credential data is cut short.'];
        yield 'empty identifier' => [str_repeat("\x00", 16)."\x00\x00", 0x41, 'The credential identifier is empty, too long or cut short.'];
        yield 'long identifier' => [str_repeat("\x00", 16)."\x04\x00".str_repeat("\x00", 1024), 0x41, 'The credential identifier is empty, too long or cut short.'];
        yield 'cut identifier' => [str_repeat("\x00", 16)."\x00\x05abc", 0x41, 'The credential identifier is empty, too long or cut short.'];
        yield 'key not a map' => [str_repeat("\x00", 16)."\x00\x01a\x01", 0x41, 'The credential public key is a COSE map.'];
        yield 'bytes after' => ["\x00", 0x01, 'The authenticator data holds bytes after its last part.'];
    }

    public function testAuthenticatorDataHoldsAtLeast37Bytes(): void
    {
        $this->expectException(MalformedInput::class);
        $this->expectExceptionMessageIsOrContains('The authenticator data holds 37 to 4096 bytes.');

        AuthenticatorData::parse(str_repeat("\x00", 36));
    }

    public function testAuthenticatorDataOf4096BytesIsReadAndOneMoreIsNot(): void
    {
        // A header of 37 bytes with the extensions flag, then one CBOR byte string that fills the rest.
        $data = str_repeat("\x00", 32)."\x81\x00\x00\x00\x00\x59".pack('n', 4056).str_repeat('e', 4056);

        self::assertSame(AuthenticatorData::MAX_LENGTH, \strlen($data));
        self::assertTrue(AuthenticatorData::parse($data)->has(AuthenticatorData::EXTENSIONS));

        $this->expectException(MalformedInput::class);
        $this->expectExceptionMessageIsOrContains('The authenticator data holds 37 to 4096 bytes.');

        AuthenticatorData::parse(str_repeat("\x00", 32)."\x81\x00\x00\x00\x00\x59".pack('n', 4057).str_repeat('e', 4057));
    }

    public function testACredentialIdentifierOf1023BytesIsAccepted(): void
    {
        $authenticator = new Device(credentialId: str_repeat('i', 1023));
        $data = AuthenticatorData::parse($authenticator->authenticatorData(0x41, str_repeat("\x00", 16)."\x03\xFF".str_repeat('i', 1023).$authenticator->coseKey()));

        self::assertSame(1023, \strlen((string) $data->credentialId));
    }

    public function testClientDataChecks(): void
    {
        $data = ClientData::parse('{"type":"webauthn.get","challenge":"abc","origin":"https://example.com"}');
        $data->assert('webauthn.get', 'abc', ['https://example.com']);
        self::assertFalse($data->crossOrigin);

        foreach ([
            ['webauthn.create', 'abc', ['https://example.com'], 'another ceremony'],
            ['webauthn.get', 'abd', ['https://example.com'], 'another challenge'],
            ['webauthn.get', 'abc', ['https://evil.example'], 'not allowed'],
        ] as [$type, $challenge, $origins, $message]) {
            try {
                $data->assert($type, $challenge, $origins);
                self::fail($message);
            } catch (VerificationFailed $verificationFailed) {
                self::assertStringContainsString($message, $verificationFailed->getMessage());
            }
        }

        $this->expectException(VerificationFailed::class);
        ClientData::parse('{"type":"webauthn.get","challenge":"abc","origin":"https://example.com","crossOrigin":true}')->assert('webauthn.get', 'abc', ['https://example.com']);
    }

    #[DataProvider('badClientData')]
    public function testClientDataOutOfShapeIsRefused(string $json, string $message): void
    {
        $this->expectException(MalformedInput::class);
        $this->expectExceptionMessageIsOrContains($message);

        ClientData::parse($json);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function malformedCbor(): iterable
    {
        yield 'empty' => ['', 'The CBOR item is cut short.'];
        yield 'trailing' => ["\x01\x02", 'The CBOR item is followed by more bytes.'];
        yield 'float' => ["\xF9\x00\x00", 'The CBOR simple value or float is not read.'];
        yield 'tag' => ["\xC0\x01", 'CBOR tags are not read.'];
        yield 'indefinite' => ["\x9F\x01\xFF", 'Indefinite CBOR lengths are not read.'];
        yield 'reserved' => ["\x1C", 'Indefinite CBOR lengths are not read.'];
        yield 'too large' => ["\x1B\xFF\xFF\xFF\xFF\xFF\xFF\xFF\xFF", 'The CBOR integer is too large.'];
        yield 'bytes cut' => ["\x42\x01", 'The CBOR item is cut short.'];
        yield 'huge array' => ["\x9A\xFF\xFF\xFF\xFF", 'The CBOR container announces more items than bytes left.'];
        yield 'huge map' => ["\xA2\x01", 'The CBOR container announces more items than bytes left.'];
        yield 'map of the largest count' => ["\xBB\x7F\xFF\xFF\xFF\xFF\xFF\xFF\xFF\x01\x01", 'The CBOR container announces more items than bytes left.'];
        yield 'map of three bytes for two items' => ["\xA2\x01\x01\x01", 'The CBOR container announces more items than bytes left.'];
        yield 'list key' => ["\xA1\x80\x01", 'A CBOR map is keyed by distinct integers or texts.'];
        yield 'duplicate key' => ["\xA2\x01\x01\x01\x02", 'A CBOR map is keyed by distinct integers or texts.'];
        yield 'numeric text key' => ["\xA1\x61\x31\x01", 'A CBOR map is keyed by distinct integers or texts.'];
        yield 'invalid text' => ["\x61\xFF", 'The CBOR text is not UTF-8.'];
        yield 'deep' => [str_repeat("\x81", 9)."\x01", 'The CBOR item is nested too deep or holds too many items.'];
        yield 'many items' => ["\x99\x04\x01".str_repeat("\x01", 1025), 'The CBOR item is nested too deep or holds too many items.'];
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function badCose(): iterable
    {
        yield 'not a map' => [CborEncoder::encode(1), 'A COSE key is a map.'];
        yield 'other algorithm' => [CborEncoder::encode([1 => 2, 3 => -35]), 'A passkey is an ES256, RS256 or EdDSA key.'];
        yield 'string algorithm' => [CborEncoder::encode([1 => 2, 3 => 'ES256']), 'A passkey is an ES256, RS256 or EdDSA key.'];
        yield 'type and algorithm apart' => [CborEncoder::encode([1 => 1, 3 => -7]), 'A passkey is an ES256, RS256 or EdDSA key.'];
        yield 'other curve' => [CborEncoder::encode([1 => 2, 3 => -7, -1 => 2]), 'An EC2 key is on P-256.'];
        yield 'other okp curve' => [CborEncoder::encode([1 => 1, 3 => -8, -1 => 4]), 'An OKP key is on Ed25519.'];
        yield 'missing coordinate' => [CborEncoder::encode([1 => 2, 3 => -7, -1 => 1, -2 => CborEncoder::bytes(str_repeat("\x01", 32))]), 'The COSE key has no member -3.'];
        yield 'empty coordinate' => [CborEncoder::encode([1 => 1, 3 => -8, -1 => 6, -2 => CborEncoder::bytes('')]), 'The COSE key has no member -2.'];
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function badClientData(): iterable
    {
        yield 'too long' => [str_repeat(' ', 4097), 'The client data is too long.'];
        yield 'not json' => ['{', 'The client data is not JSON.'];
        yield 'too deep' => ['{"a":{"b":{"c":{"d":1}}}}', 'The client data is not JSON.'];
        yield 'missing origin' => ['{"type":"webauthn.get","challenge":"abc"}', 'The client data has a type, a challenge and an origin.'];
        yield 'not an object' => ['"abc"', 'The client data has a type, a challenge and an origin.'];
    }

    public function testAnRsaModulusHasAtLeast2048BitsAndTheExponentAtMost8Bytes(): void
    {
        self::assertSame(Algorithm::RS256, $this->rsa(str_repeat("\x01", 256), "\x01\x00\x01")->algorithm);
        self::assertSame(Algorithm::RS256, $this->rsa(str_repeat("\x01", 256), str_repeat("\x01", 8))->algorithm);

        foreach ([[255, 3], [256, 9], [256, 0]] as [$modulus, $exponent]) {
            try {
                $this->rsa(str_repeat("\x01", $modulus), str_repeat("\x01", $exponent));
                self::fail('Accepted.');
            } catch (MalformedInput) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testTheLeadingZeroBytesOfAnRsaKeyAreNotCounted(): void
    {
        self::assertSame(Algorithm::RS256, $this->rsa("\x00".str_repeat("\x01", 256), "\x00\x01\x00\x01")->algorithm);
        self::assertSame(Algorithm::RS256, $this->rsa(str_repeat("\x01", 256), "\x00".str_repeat("\x01", 8))->algorithm);

        foreach ([["\x00".str_repeat("\x01", 255), "\x03"], [str_repeat("\x01", 256), "\x00"]] as [$modulus, $exponent]) {
            try {
                $this->rsa($modulus, $exponent);
                self::fail('Accepted.');
            } catch (MalformedInput) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testACoseKeyIsReadFromItsMap(): void
    {
        $key = new Device()->coseKey();

        self::assertIsArray(Cbor::decode($key));
        self::assertSame(Algorithm::ES256, PublicKey::fromCose($key)->algorithm);
    }

    public function testACborIntegerMayBeZeroOnEightBytes(): void
    {
        self::assertSame(0, Cbor::decode("\x1B".str_repeat("\x00", 8)));
    }

    public function testACborIntegerIsBigEndian(): void
    {
        self::assertSame(258, Cbor::decode("\x19\x01\x02"));
        self::assertSame(16_909_060, Cbor::decode("\x1A\x01\x02\x03\x04"));
        self::assertSame(72_623_859_790_382_856, Cbor::decode("\x1B\x01\x02\x03\x04\x05\x06\x07\x08"));
        self::assertSame(-259, Cbor::decode("\x39\x01\x02"));

        foreach (["\x1B\x80".str_repeat("\x00", 7), "\x1B".str_repeat("\xFF", 8)] as $bytes) {
            try {
                Cbor::decode($bytes);
                self::fail('Accepted.');
            } catch (MalformedInput $malformedInput) {
                self::assertSame('The CBOR integer is too large.', $malformedInput->getMessage());
            }
        }
    }

    public function testACborMapIsNestedAtMostEightLevels(): void
    {
        $nested = static fn (int $levels, string $inner): string => str_repeat("\x81", $levels).$inner;

        foreach ([[7, true], [8, false]] as [$levels, $accepted]) {
            try {
                Cbor::decode($nested($levels, "\xA1\x01\x01"));
                self::assertTrue($accepted, 'Accepted beyond the depth.');
            } catch (MalformedInput $malformedInput) {
                self::assertFalse($accepted, $malformedInput->getMessage());
            }
        }
    }

    public function testACborMapKeyThatIsNestedTooDeepIsReportedAsSuch(): void
    {
        // A map at depth 8 whose key is an empty array: the key is read at depth 9.
        try {
            Cbor::decode(str_repeat("\x81", 8)."\xA1\x80\x01");
            self::fail('Accepted.');
        } catch (MalformedInput $malformedInput) {
            self::assertSame('The CBOR item is nested too deep or holds too many items.', $malformedInput->getMessage());
        }

        // The same map one level up: the key is read at depth 8 and refused as a key.
        try {
            Cbor::decode(str_repeat("\x81", 7)."\xA1\x80\x01");
            self::fail('Accepted.');
        } catch (MalformedInput $malformedInput) {
            self::assertSame('A CBOR map is keyed by distinct integers or texts.', $malformedInput->getMessage());
        }
    }

    public function testTheClientDataIsAtMost4096BytesAndFourLevelsDeep(): void
    {
        $json = static fn (int $length): string => str_pad('{"type":"t","challenge":"c","origin":"o"}', $length, ' ');

        self::assertSame('t', ClientData::parse($json(4096))->type);

        try {
            ClientData::parse($json(4097));
            self::fail('Accepted.');
        } catch (MalformedInput $malformedInput) {
            self::assertSame('The client data is too long.', $malformedInput->getMessage());
        }

        self::assertSame('t', ClientData::parse('{"type":"t","challenge":"c","origin":"o","x":{"y":{"z":1}}}')->type);
        $this->expectException(MalformedInput::class);

        ClientData::parse('{"type":"t","challenge":"c","origin":"o","x":{"y":{"z":{"w":1}}}}');
    }

    public function testTheClientDataNeedsItsThreeMembers(): void
    {
        foreach (['{"challenge":"c","origin":"o"}', '{"type":"t","origin":"o"}', '{"type":"t","challenge":"c"}', '{"type":1,"challenge":"c","origin":"o"}', '"text"', '5'] as $json) {
            try {
                ClientData::parse($json);
                self::fail($json);
            } catch (MalformedInput $malformedInput) {
                self::assertSame('The client data has a type, a challenge and an origin.', $malformedInput->getMessage());
            }
        }
    }

    public function testTheAuthenticatorDataKeepsTheCounterOfFourBytes(): void
    {
        $data = AuthenticatorData::parse(str_repeat("\x01", 32)."\x01\x00\x00\x01\x02");
        self::assertSame(258, $data->signCount);

        $data = AuthenticatorData::parse(str_repeat("\x01", 32)."\x01\x00\x00\x00\x00");
        self::assertSame(0, $data->signCount);

        self::assertSame(16_909_060, AuthenticatorData::parse(str_repeat("\x01", 32)."\x01\x01\x02\x03\x04")->signCount);
        self::assertSame(4_294_967_295, AuthenticatorData::parse(str_repeat("\x01", 32)."\x01\xFF\xFF\xFF\xFF")->signCount);
    }

    public function testACredentialIdentifierThatFillsTheRestLeavesNoKey(): void
    {
        $bytes = str_repeat("\x01", 32)."\x41\x00\x00\x00\x00".str_repeat("\x02", 16)."\x00\x04abcd";

        $this->expectException(MalformedInput::class);
        $this->expectExceptionMessageIsOrContains('The CBOR item is cut short.');

        AuthenticatorData::parse($bytes);
    }

    private function rsa(string $modulus, string $exponent): PublicKey
    {
        return PublicKey::fromCose(CborEncoder::encode([1 => 3, 3 => -257, -1 => CborEncoder::bytes($modulus), -2 => CborEncoder::bytes($exponent)]));
    }
}
