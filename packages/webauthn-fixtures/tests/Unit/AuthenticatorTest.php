<?php

declare(strict_types=1);

namespace Phil\WebauthnFixtures\Tests\Unit;

use InvalidArgumentException;
use Phil\Webauthn\Algorithm;
use Phil\Webauthn\Cbor;
use Phil\Webauthn\PublicKey;
use Phil\Webauthn\Verifier;
use Phil\WebauthnFixtures\Authenticator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use SodiumException;

/**
 * The authenticator of one algorithm, checked by phil/webauthn itself: its keys read as COSE and as SPKI, its sign-ins
 * verify, and an answer can be changed member by member or tampered with.
 */
#[CoversClass(Authenticator::class)]
final class AuthenticatorTest extends TestCase
{
    private const string CHALLENGE = 'Y2hhbGxlbmdlLTE';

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
    public function testEachKeyReadsAndEachSignInVerifies(Algorithm $algorithm): void
    {
        $authenticator = new Authenticator($algorithm);
        self::assertSame($algorithm->value, $authenticator->algorithm);
        self::assertSame($algorithm->value, new Authenticator($algorithm->value)->algorithm);

        $fromCose = PublicKey::fromCose($authenticator->cose());
        self::assertSame($algorithm, $fromCose->algorithm);
        self::assertSame($algorithm, PublicKey::fromSpki($authenticator->spki())->algorithm);
        self::assertTrue($fromCose->verify('bytes', $authenticator->sign('bytes')));
        self::assertSame($authenticator->cose(), new Authenticator($algorithm)->cose(), 'One key per algorithm and process.');
        $own = new Authenticator($algorithm, shared: false);
        self::assertNotSame($authenticator->cose(), $own->cose());
        self::assertSame($own->cose(), $own->cose(), 'A key of its own, kept.');
        self::assertTrue(PublicKey::fromCose($own->cose())->verify('bytes', $own->sign('bytes')));

        $answer = $authenticator->assert(self::CHALLENGE, signCount: 7);
        /** @var array{response: array{signature: string}} $json */
        $json = json_decode($answer['json'], true, flags: \JSON_THROW_ON_ERROR);
        $signature = (string) base64_decode(strtr($json['response']['signature'], '-_', '+/'), true);
        $verified = new Verifier('example.com', ['https://example.com'])->verifyAssertion($answer['clientDataJSON'], $answer['authenticatorData'], $signature, self::CHALLENGE, $fromCose, 6);

        self::assertSame(7, $verified->signCount);
        self::assertTrue($verified->userVerified);
    }

    public function testTheRsaKeyHasA2048BitModulus(): void
    {
        $cose = Cbor::decode(new Authenticator(Algorithm::RS256, shared: false)->cose());

        self::assertIsArray($cose);
        self::assertIsString($cose[-1]);
        self::assertSame(256, \strlen($cose[-1]));
        self::assertGreaterThanOrEqual(0x80, \ord($cose[-1][0]));
        self::assertSame("\x01\x00\x01", $cose[-2]);
    }

    public function testTheAnswerAsABrowserWritesIt(): void
    {
        $answer = new Authenticator()->assert(self::CHALLENGE);
        $json = json_decode($answer['json'], true, flags: \JSON_THROW_ON_ERROR);

        self::assertIsArray($json);
        self::assertSame('Y3JlZGVudGlhbC0x', $json['id']);
        self::assertSame('Y3JlZGVudGlhbC0x', $json['rawId']);
        self::assertSame('public-key', $json['type']);
        self::assertSame('platform', $json['authenticatorAttachment']);
        self::assertSame([], $json['clientExtensionResults']);
        self::assertIsArray($json['response']);
        self::assertSame('dXNlci0x', $json['response']['userHandle']);
        self::assertSame(Authenticator::encode($answer['clientDataJSON']), $json['response']['clientDataJSON']);
        self::assertSame(Authenticator::encode($answer['authenticatorData']), $json['response']['authenticatorData']);
        self::assertSame('{"type":"webauthn.get","challenge":"'.self::CHALLENGE.'","origin":"https://example.com","crossOrigin":false}', $answer['clientDataJSON']);
        self::assertSame(hash('sha256', 'example.com', true)."\x05\x00\x00\x00\x01", $answer['authenticatorData']);
    }

    public function testEachPartCanBeChanged(): void
    {
        $answer = new Authenticator()->assert(
            self::CHALLENGE,
            credentialId: 'other',
            rpId: 'example.org',
            flags: 0x1D,
            signCount: 0x01020304,
            clientData: ['origin' => 'https://evil.example', 'topOrigin' => 'https://top.example'],
            userHandle: null,
            extensions: "\xA0",
            tamper: static fn (array $answer): array => ['tampered' => true] + $answer,
        );
        $json = json_decode($answer['json'], true, flags: \JSON_THROW_ON_ERROR);

        self::assertIsArray($json);
        self::assertTrue($json['tampered']);
        self::assertSame('b3RoZXI', $json['id']);
        self::assertIsArray($json['response']);
        self::assertNull($json['response']['userHandle']);
        self::assertSame('{"origin":"https://evil.example","topOrigin":"https://top.example","type":"webauthn.get","challenge":"'.self::CHALLENGE.'","crossOrigin":false}', $answer['clientDataJSON']);
        self::assertSame(hash('sha256', 'example.org', true)."\x1D\x01\x02\x03\x04\xA0", $answer['authenticatorData']);
    }

    public function testEncodings(): void
    {
        self::assertSame('', Authenticator::encode(''));
        self::assertSame('-_8', Authenticator::encode("\xFB\xFF"));
        self::assertSame('YQ', Authenticator::encode('a'));

        $pem = "-----BEGIN PUBLIC KEY-----\nAQID\nBA==\n-----END PUBLIC KEY-----\n";
        self::assertSame("\x01\x02\x03\x04", Authenticator::der($pem));
    }

    public function testWhatIsNotAPemKeyIsRefused(): void
    {
        try {
            Authenticator::der(false);
            self::fail('No PEM, no DER.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('No PEM.', $runtimeException->getMessage());
        }

        $this->expectException(SodiumException::class);

        Authenticator::der('-----BEGIN PUBLIC KEY-----!!-----END PUBLIC KEY-----');
    }

    public function testAnotherAlgorithmIsRefused(): void
    {
        try {
            new Authenticator(-35);
            self::fail('ES384 is not one of the three.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame('ES256 (-7), RS256 (-257) or EdDSA (-8).', $invalidArgumentException->getMessage());
        }
    }
}
