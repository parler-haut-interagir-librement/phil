<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Unit\Domain;

use Phil\IdentityProviderBundle\Domain\Encoding\Base64Url;
use Phil\IdentityProviderBundle\Domain\Exception\InvalidValue;
use Phil\IdentityProviderBundle\Domain\Exception\MalformedInput;
use Phil\IdentityProviderBundle\Domain\Exception\VerificationFailed;
use Phil\IdentityProviderBundle\Domain\WebAuthn\RegisteredCredential;
use Phil\IdentityProviderBundle\Domain\WebAuthn\RelyingParty;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\Authenticator;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\Cbor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;

#[CoversClass(RelyingParty::class)]
#[CoversClass(RegisteredCredential::class)]
final class WebAuthnTest extends TestCase
{
    public function testTheOptionsOfBothCeremonies(): void
    {
        $party = new RelyingParty('example.com', 'Example', ['https://example.com']);

        self::assertSame([
            'challenge' => 'c',
            'rp' => ['id' => 'example.com', 'name' => 'Example'],
            'user' => ['id' => Base64Url::encode('USER'), 'name' => 'ada@example.com', 'displayName' => 'Ada'],
            'pubKeyCredParams' => [['type' => 'public-key', 'alg' => -8], ['type' => 'public-key', 'alg' => -7], ['type' => 'public-key', 'alg' => -257]],
            'timeout' => 300_000,
            'excludeCredentials' => [['type' => 'public-key', 'id' => 'abc']],
            'authenticatorSelection' => ['residentKey' => 'required', 'requireResidentKey' => true, 'userVerification' => 'preferred'],
            'attestation' => 'none',
        ], $party->creationOptions('c', 'USER', 'ada@example.com', 'Ada', ['abc']));
        self::assertSame(['challenge' => 'c', 'rpId' => 'example.com', 'timeout' => 300_000, 'allowCredentials' => [], 'userVerification' => 'required'], new RelyingParty('example.com', 'Example', ['https://example.com'], true)->requestOptions('c'));
        self::assertSame(43, \strlen(RelyingParty::challenge()));
        self::assertNotSame(RelyingParty::challenge(), RelyingParty::challenge());
    }

    #[DoesNotPerformAssertions]
    public function testARelyingPartyHasAnIdentifierANameAndAnOrigin(): void
    {
        foreach ([['', 'n', ['o']], ['i', '', ['o']], ['i', 'n', []]] as [$id, $name, $origins]) {
            try {
                new RelyingParty($id, $name, $origins);
                self::fail('Accepted.');
            } catch (InvalidValue) {
            }
        }
    }

    public function testARegistrationAndASignIn(): void
    {
        $party = new RelyingParty('example.com', 'Example', ['https://example.com']);
        $authenticator = new Authenticator(flags: 0x1D);
        $response = json_decode($authenticator->register('chal'), true);
        self::assertIsArray($response);
        self::assertIsArray($response['response']);
        self::assertIsString($response['response']['clientDataJSON']);
        self::assertIsString($response['response']['attestationObject']);
        $credential = $party->verifyRegistration(Base64Url::decode($response['response']['clientDataJSON']), Base64Url::decode($response['response']['attestationObject']), 'chal');

        self::assertSame($authenticator->credentialId, $credential->credentialId);
        self::assertSame($authenticator->coseKey(), $credential->coseKey);
        self::assertSame(0, $credential->signCount);
        self::assertTrue($credential->userVerified);
        self::assertTrue($credential->backupEligible);
        self::assertTrue($credential->backedUp);
        self::assertSame(16, \strlen($credential->aaguid));

        [$clientData, $authData, $signature] = $authenticator->assertion('next');
        $assertion = $party->verifyAssertion($clientData, $authData, $signature, 'next', $credential->coseKey, 0);

        self::assertSame(1, $assertion->signCount);
        self::assertTrue($assertion->userVerified);
        self::assertTrue($assertion->backedUp);
    }

    public function testAnAuthenticatorWithoutCounterSignsInAgain(): void
    {
        $party = new RelyingParty('example.com', 'Example', ['https://example.com']);
        $authenticator = new Authenticator(counts: false, flags: 0x01);
        [$clientData, $authData, $signature] = $authenticator->assertion('c');
        $assertion = $party->verifyAssertion($clientData, $authData, $signature, 'c', $authenticator->coseKey(), 0);

        self::assertSame(0, $assertion->signCount);
        self::assertFalse($assertion->userVerified);
        self::assertFalse($assertion->backedUp);
    }

    public function testAClonedAuthenticatorIsRefused(): void
    {
        $party = new RelyingParty('example.com', 'Example', ['https://example.com']);
        $authenticator = new Authenticator();
        [$clientData, $authData, $signature] = $authenticator->assertion('c');

        foreach ([1, 2] as $stored) {
            try {
                $party->verifyAssertion($clientData, $authData, $signature, 'c', $authenticator->coseKey(), $stored);
                self::fail('Accepted a counter that did not move forward.');
            } catch (VerificationFailed $verificationFailed) {
                self::assertStringContainsString('cloned', $verificationFailed->getMessage());
            }
        }

        $counterless = new Authenticator(counts: false);
        [$clientData, $authData, $signature] = $counterless->assertion('c');
        $this->expectException(VerificationFailed::class);
        $party->verifyAssertion($clientData, $authData, $signature, 'c', $counterless->coseKey(), 3);
    }

    public function testASignInIsRefusedForEachBrokenProof(): void
    {
        $party = new RelyingParty('example.com', 'Example', ['https://example.com'], true);
        $authenticator = new Authenticator(flags: 0x05);
        [$clientData, $authData, $signature] = $authenticator->assertion('c');
        $cases = [
            'signature' => [$clientData, $authData, strrev($signature), 'does not verify'],
            'relying party' => [$clientData, hash('sha256', 'evil.example', true).substr($authData, 32), $signature, 'another relying party'],
            'not present' => [$clientData, substr($authData, 0, 32)."\x04".substr($authData, 33), $signature, 'not present'],
            'not verified' => [$clientData, substr($authData, 0, 32)."\x01".substr($authData, 33), $signature, 'not verified'],
        ];

        foreach ($cases as $case => [$client, $data, $sig, $message]) {
            try {
                $party->verifyAssertion($client, $data, $sig, 'c', $authenticator->coseKey(), 0);
                self::fail($case);
            } catch (VerificationFailed $verificationFailed) {
                self::assertStringContainsString($message, $verificationFailed->getMessage(), $case);
            }
        }
    }

    public function testASignInThatCannotBeReadIsMalformed(): void
    {
        $authenticator = new Authenticator();
        [, $authData, $signature] = $authenticator->assertion('c');

        $this->expectException(MalformedInput::class);
        $this->expectExceptionMessageIsOrContains('The client data is not JSON.');

        new RelyingParty('example.com', 'Example', ['https://example.com'])->verifyAssertion('{', $authData, $signature, 'c', $authenticator->coseKey(), 0);
    }

    public function testARegistrationIsRefusedForEachBrokenPart(): void
    {
        $party = new RelyingParty('example.com', 'Example', ['https://example.com']);
        $authenticator = new Authenticator();
        $clientData = $authenticator->clientData('webauthn.create', 'c');
        $attested = random_bytes(16).pack('n', 3).'abc'.$authenticator->coseKey();

        foreach ([
            'too long' => [str_repeat("\x00", 16_385), MalformedInput::class],
            'not a map' => [Cbor::encode([1]), MalformedInput::class],
            'no format' => [Cbor::encode(['authData' => Cbor::bytes($authenticator->authenticatorData(0x41, $attested))]), MalformedInput::class],
            'no credential' => [Cbor::encode(['fmt' => 'none', 'attStmt' => [], 'authData' => Cbor::bytes($authenticator->authenticatorData(0x01))]), VerificationFailed::class],
            'bad key' => [Cbor::encode(['fmt' => 'none', 'attStmt' => [], 'authData' => Cbor::bytes($authenticator->authenticatorData(0x41, random_bytes(16).pack('n', 3).'abc'.Cbor::encode([1 => 2, 3 => -35])))]), MalformedInput::class],
        ] as $case => [$object, $exception]) {
            try {
                $party->verifyRegistration($clientData, $object, 'c');
                self::fail($case);
            } catch (MalformedInput|VerificationFailed $refused) {
                self::assertInstanceOf($exception, $refused, $case);
            }
        }

        $this->expectException(VerificationFailed::class);
        $party->verifyRegistration($authenticator->clientData('webauthn.get', 'c'), Cbor::encode(['fmt' => 'none', 'attStmt' => [], 'authData' => Cbor::bytes($authenticator->authenticatorData(0x41, $attested))]), 'c');
    }
}
