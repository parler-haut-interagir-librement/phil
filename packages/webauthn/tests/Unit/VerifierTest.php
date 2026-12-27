<?php

declare(strict_types=1);

namespace Phil\Webauthn\Tests\Unit;

use Closure;
use InvalidArgumentException;
use Phil\Webauthn\AuthenticatorData;
use Phil\Webauthn\ClientData;
use Phil\Webauthn\Exception\MalformedInput;
use Phil\Webauthn\Exception\VerificationFailed;
use Phil\Webauthn\PublicKey;
use Phil\Webauthn\VerifiedAssertion;
use Phil\Webauthn\Verifier;
use Phil\WebauthnFixtures\CborEncoder;
use Phil\WebauthnFixtures\Device;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Throwable;

#[CoversClass(Verifier::class)]
#[CoversClass(VerifiedAssertion::class)]
#[CoversClass(ClientData::class)]
#[CoversClass(AuthenticatorData::class)]
#[CoversClass(VerificationFailed::class)]
#[CoversClass(MalformedInput::class)]
final class VerifierTest extends TestCase
{
    private const string CHALLENGE = 'Y2hhbGxlbmdl';

    public function testARelyingPartyHasAnIdentifierAndAnOrigin(): void
    {
        $verifier = new Verifier('example.com', ['https://example.com']);

        self::assertSame('example.com', $verifier->rpId);
        self::assertSame(['https://example.com'], $verifier->origins);
        self::assertTrue($verifier->requireUserVerification);

        foreach ([['', ['https://example.com']], ['example.com', []]] as [$id, $origins]) {
            try {
                new Verifier($id, $origins);
                self::fail('A relying party without identifier or origin is refused.');
            } catch (InvalidArgumentException $invalid) {
                self::assertSame('A relying party has an identifier and at least one origin.', $invalid->getMessage());
            }
        }
    }

    public function testARegistrationGivesTheCredential(): void
    {
        $device = new Device();
        $data = new Verifier('example.com', ['https://example.com'])->verifyRegistration(
            $device->clientData(ClientData::CREATE, self::CHALLENGE),
            $device->authenticatorData(0x5D, self::attested($device)),
            self::CHALLENGE,
        );

        self::assertSame($device->credentialId, $data->credentialId);
        self::assertSame($device->coseKey(), $data->coseKey);
        self::assertTrue($data->has(AuthenticatorData::BACKED_UP));
    }

    /**
     * @return iterable<string, array{Closure(Device): array{string, string}, class-string, string}>
     */
    public static function brokenRegistrations(): iterable
    {
        yield 'a sign-in' => [static fn (Device $d): array => [$d->clientData(ClientData::GET, self::CHALLENGE), $d->authenticatorData(0x45, self::attested($d))], VerificationFailed::class, 'another ceremony'];
        yield 'another challenge' => [static fn (Device $d): array => [$d->clientData(ClientData::CREATE, 'b3RoZXI'), $d->authenticatorData(0x45, self::attested($d))], VerificationFailed::class, 'another challenge'];
        yield 'another origin' => [static fn (Device $d): array => [$d->clientData(ClientData::CREATE, self::CHALLENGE, 'https://evil.example'), $d->authenticatorData(0x45, self::attested($d))], VerificationFailed::class, 'origin that is not allowed'];
        yield 'nobody present' => [static fn (Device $d): array => [$d->clientData(ClientData::CREATE, self::CHALLENGE), $d->authenticatorData(0x44, self::attested($d))], VerificationFailed::class, 'not present'];
        yield 'nobody verified' => [static fn (Device $d): array => [$d->clientData(ClientData::CREATE, self::CHALLENGE), $d->authenticatorData(0x41, self::attested($d))], VerificationFailed::class, 'not verified'];
        yield 'backed up without being eligible' => [static fn (Device $d): array => [$d->clientData(ClientData::CREATE, self::CHALLENGE), $d->authenticatorData(0x55, self::attested($d))], VerificationFailed::class, 'without being eligible for backup'];
        yield 'a top origin' => [static fn (Device $d): array => [str_replace('}', ',"topOrigin":"https://example.com"}', $d->clientData(ClientData::CREATE, self::CHALLENGE)), $d->authenticatorData(0x45, self::attested($d))], VerificationFailed::class, 'origin that is not allowed'];
        yield 'no credential' => [static fn (Device $d): array => [$d->clientData(ClientData::CREATE, self::CHALLENGE), $d->authenticatorData(0x05)], VerificationFailed::class, 'carries no credential'];
        yield 'a key of another curve' => [static fn (Device $d): array => [$d->clientData(ClientData::CREATE, self::CHALLENGE), $d->authenticatorData(0x45, str_repeat("\x00", 16)."\x00\x01c".CborEncoder::encode([1 => 2, 3 => -7, -1 => 2, -2 => CborEncoder::bytes('x'), -3 => CborEncoder::bytes('y')]))], MalformedInput::class, 'P-256'];
    }

    /**
     * @param Closure(Device): array{string, string} $parts
     * @param class-string<Throwable>                $exception
     */
    #[DataProvider('brokenRegistrations')]
    public function testARegistrationIsRefusedForEachBrokenPart(Closure $parts, string $exception, string $message): void
    {
        [$clientData, $authenticatorData] = $parts(new Device());

        $this->expectException($exception);
        $this->expectExceptionMessageIsOrContains($message);

        new Verifier('example.com', ['https://example.com'])->verifyRegistration($clientData, $authenticatorData, self::CHALLENGE);
    }

    public function testARegistrationForAnotherRelyingPartyIsRefused(): void
    {
        $device = new Device(rpId: 'other.example');

        $this->expectException(VerificationFailed::class);
        $this->expectExceptionMessageIsOrContains('another relying party');

        new Verifier('example.com', ['https://example.com'])->verifyRegistration($device->clientData(ClientData::CREATE, self::CHALLENGE), $device->authenticatorData(0x45, self::attested($device)), self::CHALLENGE);
    }

    public function testAnAssertionGivesWhatItProved(): void
    {
        $device = new Device();
        $device->counter = 7;

        $assertion = $this->signIn(new Verifier('example.com', ['https://example.com']), $device, 0x1D, 6);

        self::assertSame(7, $assertion->signCount);
        self::assertTrue($assertion->userVerified);
        self::assertTrue($assertion->backupEligible);
        self::assertTrue($assertion->backedUp);
        self::assertSame(VerifiedAssertion::SOFTWARE_KEY, $assertion->keyMethod());

        $device->counter = 8;
        $assertion = $this->signIn(new Verifier('example.com', ['https://example.com'], requireUserVerification: false), $device, 0x01, 7);

        self::assertFalse($assertion->userVerified);
        self::assertFalse($assertion->backupEligible);
        self::assertFalse($assertion->backedUp);
        self::assertSame('hwk', $assertion->keyMethod());
    }

    public function testAnAuthenticatorWithoutCounterSignsInAgain(): void
    {
        $assertion = $this->signIn(new Verifier('example.com', ['https://example.com']), new Device(), 0x05, 0);

        self::assertSame(0, $assertion->signCount);
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function countersThatDoNotMoveForward(): iterable
    {
        yield 'the same' => [5, 5];
        yield 'behind' => [4, 5];
        yield 'zero after a count' => [0, 5];
    }

    #[DataProvider('countersThatDoNotMoveForward')]
    public function testACounterThatDoesNotMoveForwardBetraysAClone(int $counter, int $stored): void
    {
        $device = new Device();
        $device->counter = $counter;

        $this->expectException(VerificationFailed::class);
        $this->expectExceptionMessageIsOrContains('may be cloned');

        $this->signIn(new Verifier('example.com', ['https://example.com']), $device, 0x05, $stored);
    }

    public function testAnAssertionNeedsTheVerificationAsked(): void
    {
        $this->expectException(VerificationFailed::class);
        $this->expectExceptionMessageIsOrContains('not verified');

        $this->signIn(new Verifier('example.com', ['https://example.com']), new Device(), 0x01, 0);
    }

    public function testAnAssertionOfAnotherKeyIsRefused(): void
    {
        $device = new Device();
        $clientData = $device->clientData(ClientData::GET, self::CHALLENGE);
        $authenticatorData = $device->authenticatorData(0x05);

        $this->expectException(VerificationFailed::class);
        $this->expectExceptionMessageIsOrContains('signature of the passkey does not verify');

        new Verifier('example.com', ['https://example.com'])->verifyAssertion($clientData, $authenticatorData, $device->signature($authenticatorData.hash('sha256', $clientData, true)), self::CHALLENGE, PublicKey::fromCose(new Device()->coseKey()), 0);
    }

    public function testTheSignatureCoversTheHashOfTheClientData(): void
    {
        $device = new Device();
        $clientData = $device->clientData(ClientData::GET, self::CHALLENGE);
        $authenticatorData = $device->authenticatorData(0x05);

        $this->expectException(VerificationFailed::class);
        $this->expectExceptionMessageIsOrContains('does not verify');

        new Verifier('example.com', ['https://example.com'])->verifyAssertion($clientData, $authenticatorData, $device->signature($authenticatorData.$clientData), self::CHALLENGE, PublicKey::fromCose($device->coseKey()), 0);
    }

    /**
     * @return iterable<string, array{Closure(Device): array{string, string}, class-string, string}>
     */
    public static function brokenAssertions(): iterable
    {
        yield 'a registration' => [static fn (Device $d): array => [$d->clientData(ClientData::CREATE, self::CHALLENGE), $d->authenticatorData(0x05)], VerificationFailed::class, 'another ceremony'];
        yield 'another challenge' => [static fn (Device $d): array => [$d->clientData(ClientData::GET, 'b3RoZXI'), $d->authenticatorData(0x05)], VerificationFailed::class, 'another challenge'];
        yield 'another origin' => [static fn (Device $d): array => [$d->clientData(ClientData::GET, self::CHALLENGE, 'https://example.com:8443'), $d->authenticatorData(0x05)], VerificationFailed::class, 'origin that is not allowed'];
        yield 'a cross-origin frame' => [static fn (Device $d): array => [str_replace('"crossOrigin":false', '"crossOrigin":true', $d->clientData(ClientData::GET, self::CHALLENGE)), $d->authenticatorData(0x05)], VerificationFailed::class, 'origin that is not allowed'];
        yield 'a top origin' => [static fn (Device $d): array => [str_replace('}', ',"topOrigin":"https://example.com"}', $d->clientData(ClientData::GET, self::CHALLENGE)), $d->authenticatorData(0x05)], VerificationFailed::class, 'origin that is not allowed'];
        yield 'backed up without being eligible' => [static fn (Device $d): array => [$d->clientData(ClientData::GET, self::CHALLENGE), $d->authenticatorData(0x15)], VerificationFailed::class, 'without being eligible for backup'];
        yield 'nobody present' => [static fn (Device $d): array => [$d->clientData(ClientData::GET, self::CHALLENGE), $d->authenticatorData(0x04)], VerificationFailed::class, 'not present'];
        yield 'another relying party' => [static fn (Device $d): array => [$d->clientData(ClientData::GET, self::CHALLENGE), hash('sha256', 'other.example', true).substr($d->authenticatorData(0x05), 32)], VerificationFailed::class, 'another relying party'];
        yield 'a credential' => [static fn (Device $d): array => [$d->clientData(ClientData::CREATE, self::CHALLENGE), $d->authenticatorData(0x45, self::attested($d))], MalformedInput::class, 'carries no credential'];
        yield 'client data that is not JSON' => [static fn (Device $d): array => ['{', $d->authenticatorData(0x05)], MalformedInput::class, 'not JSON'];
        yield 'authenticator data cut short' => [static fn (Device $d): array => [$d->clientData(ClientData::GET, self::CHALLENGE), str_repeat("\x05", 36)], MalformedInput::class, '37 to 4096'];
    }

    /**
     * @param Closure(Device): array{string, string} $parts
     * @param class-string<Throwable>                $exception
     */
    #[DataProvider('brokenAssertions')]
    public function testAnAssertionIsRefusedForEachBrokenProof(Closure $parts, string $exception, string $message): void
    {
        $device = new Device();
        [$clientData, $authenticatorData] = $parts($device);

        $this->expectException($exception);
        $this->expectExceptionMessageIsOrContains($message);

        new Verifier('example.com', ['https://example.com'])->verifyAssertion($clientData, $authenticatorData, $device->signature($authenticatorData.hash('sha256', $clientData, true)), self::CHALLENGE, PublicKey::fromCose($device->coseKey()), 0);
    }

    public function testABackupEligibilityThatDoesNotChangeIsAccepted(): void
    {
        $verifier = new Verifier('example.com', ['https://example.com']);

        self::assertFalse($this->signIn($verifier, new Device(), 0x05, 0, false)->backupEligible);
        self::assertFalse($this->signIn($verifier, new Device(), 0x0D, 0, true)->backedUp);
        self::assertTrue($this->signIn($verifier, new Device(), 0x1D, 0, true)->backedUp);
    }

    /**
     * @return iterable<string, array{int, bool}>
     */
    public static function eligibilitiesThatChanged(): iterable
    {
        yield 'gained' => [0x0D, false];
        yield 'gained, and backed up' => [0x1D, false];
        yield 'lost' => [0x05, true];
    }

    #[DataProvider('eligibilitiesThatChanged')]
    public function testABackupEligibilityThatChangedSinceTheRegistrationIsRefused(int $flags, bool $stored): void
    {
        $this->expectException(VerificationFailed::class);
        $this->expectExceptionMessageIsOrContains('changed its backup eligibility');

        $this->signIn(new Verifier('example.com', ['https://example.com']), new Device(), $flags, 0, $stored);
    }

    public function testATopOriginOfAnyValueCountsAsAFrame(): void
    {
        self::assertTrue(ClientData::parse('{"type":"t","challenge":"c","origin":"o","topOrigin":"https://example.com"}')->crossOrigin);
        self::assertTrue(ClientData::parse('{"type":"t","challenge":"c","origin":"o","crossOrigin":false,"topOrigin":null}')->crossOrigin);
    }

    public function testClientDataOfAnyOtherCrossOriginValueCountsAsAFrame(): void
    {
        self::assertTrue(ClientData::parse('{"type":"t","challenge":"c","origin":"o","crossOrigin":"no"}')->crossOrigin);
        self::assertTrue(ClientData::parse('{"type":"t","challenge":"c","origin":"o","crossOrigin":0}')->crossOrigin);
        self::assertFalse(ClientData::parse('{"type":"t","challenge":"c","origin":"o","crossOrigin":false}')->crossOrigin);
        self::assertFalse(ClientData::parse('{"type":"t","challenge":"c","origin":"o"}')->crossOrigin);
    }

    /**
     * The attested credential data of the device: its AAGUID, identifier and COSE key.
     */
    private static function attested(Device $device): string
    {
        return str_repeat("\x00", 16).pack('n', \strlen($device->credentialId)).$device->credentialId.$device->coseKey();
    }

    private function signIn(Verifier $verifier, Device $device, int $flags, int $stored, ?bool $storedBackupEligible = null): VerifiedAssertion
    {
        $clientData = $device->clientData(ClientData::GET, self::CHALLENGE);
        $authenticatorData = $device->authenticatorData($flags);

        return $verifier->verifyAssertion($clientData, $authenticatorData, $device->signature($authenticatorData.hash('sha256', $clientData, true)), self::CHALLENGE, PublicKey::fromCose($device->coseKey()), $stored, $storedBackupEligible);
    }
}
