<?php

declare(strict_types=1);

namespace Phil\Webauthn\Tests\Unit;

use Phil\Webauthn\AuthenticatorData;
use Phil\Webauthn\Cbor;
use Phil\Webauthn\ClientData;
use Phil\Webauthn\Exception\MalformedInput;
use Phil\Webauthn\Exception\VerificationFailed;
use Phil\Webauthn\PublicKey;
use Phil\Webauthn\Verifier;
use Phil\WebauthnFixtures\W3cExample;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The readers and the verifier against the examples of the W3C, which none of our writers made.
 */
#[CoversClass(Verifier::class)]
#[CoversClass(ClientData::class)]
#[CoversClass(AuthenticatorData::class)]
#[CoversClass(PublicKey::class)]
#[CoversClass(Cbor::class)]
final class W3cExamplesTest extends TestCase
{
    private const array FRAMED = ['none-es256-crossOrigin', 'none-es256-topOrigin'];

    private const array OTHER_ALGORITHMS = ['packed-es384', 'packed-es512', 'packed-ed448'];

    /**
     * @return iterable<string, array{W3cExample}>
     */
    public static function verified(): iterable
    {
        foreach (array_diff_key(W3cExample::all(), array_flip([...self::FRAMED, ...self::OTHER_ALGORITHMS])) as $name => $example) {
            yield $name => [$example];
        }
    }

    #[DataProvider('verified')]
    public function testARegistrationAndItsSignInVerify(W3cExample $example): void
    {
        $verifier = $this->verifier();
        $registration = $verifier->verifyRegistration($example->registrationClientData, $this->authenticatorData($example), $example->registrationChallenge);

        self::assertSame($example->credentialId, $registration->credentialId);
        self::assertNotNull($registration->coseKey);

        $assertion = $verifier->verifyAssertion($example->assertionClientData, $example->authenticatorData, $example->signature, $example->assertionChallenge, PublicKey::fromCose($registration->coseKey), 0, $registration->has(AuthenticatorData::BACKUP_ELIGIBLE));

        self::assertSame(0, $assertion->signCount);
        self::assertSame($registration->has(AuthenticatorData::BACKUP_ELIGIBLE), $assertion->backupEligible);
    }

    /**
     * @return iterable<string, array{W3cExample}>
     */
    public static function framed(): iterable
    {
        foreach (self::FRAMED as $name) {
            yield $name => [W3cExample::all()[$name]];
        }
    }

    #[DataProvider('framed')]
    public function testACeremonyInAFrameIsRefusedThoughItsSignatureHolds(W3cExample $example): void
    {
        $authenticatorData = $this->authenticatorData($example);
        $coseKey = AuthenticatorData::parse($authenticatorData)->coseKey;
        self::assertNotNull($coseKey);
        $key = PublicKey::fromCose($coseKey);

        self::assertTrue($key->verify($example->authenticatorData.hash('sha256', $example->assertionClientData, true), $example->signature));

        foreach ([
            fn (): mixed => $this->verifier()->verifyRegistration($example->registrationClientData, $authenticatorData, $example->registrationChallenge),
            fn (): mixed => $this->verifier()->verifyAssertion($example->assertionClientData, $example->authenticatorData, $example->signature, $example->assertionChallenge, $key, 0),
        ] as $ceremony) {
            try {
                $ceremony();
                self::fail('A ceremony in a cross-origin frame is refused.');
            } catch (VerificationFailed $refused) {
                self::assertStringContainsString('origin that is not allowed', $refused->getMessage());
            }
        }
    }

    /**
     * @return iterable<string, array{W3cExample}>
     */
    public static function otherAlgorithms(): iterable
    {
        foreach (self::OTHER_ALGORITHMS as $name) {
            yield $name => [W3cExample::all()[$name]];
        }
    }

    #[DataProvider('otherAlgorithms')]
    public function testAKeyOfAnotherAlgorithmIsRefusedAtRegistration(W3cExample $example): void
    {
        $this->expectException(MalformedInput::class);

        $this->verifier()->verifyRegistration($example->registrationClientData, $this->authenticatorData($example), $example->registrationChallenge);
    }

    private function verifier(): Verifier
    {
        return new Verifier(W3cExample::RP_ID, [W3cExample::ORIGIN], requireUserVerification: false);
    }

    private function authenticatorData(W3cExample $example): string
    {
        $attestation = Cbor::decode($example->attestationObject);
        self::assertIsArray($attestation);
        self::assertIsString($attestation['authData']);

        return $attestation['authData'];
    }
}
