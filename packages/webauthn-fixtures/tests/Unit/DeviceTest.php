<?php

declare(strict_types=1);

namespace Phil\WebauthnFixtures\Tests\Unit;

use Phil\Webauthn\AuthenticatorData;
use Phil\Webauthn\Cbor;
use Phil\Webauthn\ClientData;
use Phil\Webauthn\PublicKey;
use Phil\Webauthn\Verifier;
use Phil\WebauthnFixtures\CborEncoder;
use Phil\WebauthnFixtures\Device;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The device with a state, checked by phil/webauthn itself: its registration gives its credential and key, its
 * sign-ins verify with the counter moving forward or held, and an attestation statement signs what it must.
 */
#[CoversClass(Device::class)]
final class DeviceTest extends TestCase
{
    private const string CHALLENGE = 'Y2hhbGxlbmdlLTE';

    public function testARegistrationGivesTheCredentialAndItsKey(): void
    {
        $device = new Device(credentialId: 'credential-1');
        $json = $this->decode($device->register(self::CHALLENGE));

        self::assertSame('Y3JlZGVudGlhbC0x', $json['id']);
        self::assertSame('Y3JlZGVudGlhbC0x', $json['rawId']);
        self::assertSame('public-key', $json['type']);
        $object = Cbor::decode($this->bytes($json['response']['attestationObject']));
        self::assertIsArray($object);
        self::assertSame('none', $object['fmt']);
        self::assertSame([], $object['attStmt']);
        self::assertIsString($object['authData']);

        $data = new Verifier('example.com', ['https://example.com'])->verifyRegistration($this->bytes($json['response']['clientDataJSON']), $object['authData'], self::CHALLENGE);

        self::assertSame('credential-1', $data->credentialId);
        self::assertSame($device->coseKey(), $data->coseKey);
        self::assertSame(0x45, $data->flags);
        self::assertSame(0, $data->signCount);
    }

    public function testAnAttestedRegistrationSignsTheDataAndTheHashOfTheClientData(): void
    {
        $device = new Device('localhost', 'http://localhost', 'id', flags: 0x1D);
        $json = $this->decode($device->registerAttested(self::CHALLENGE, static fn (string $signed, Device $self): array => ['alg' => -7, 'sig' => CborEncoder::bytes($self->signature($signed)), 'self' => $self === $device], aaguid: str_repeat("\x07", 16)));

        $object = Cbor::decode($this->bytes($json['response']['attestationObject']));
        self::assertIsArray($object);
        self::assertSame('packed', $object['fmt']);
        self::assertIsArray($object['attStmt']);
        self::assertIsString($object['authData']);
        self::assertTrue($object['attStmt']['self']);
        $clientData = $this->bytes($json['response']['clientDataJSON']);
        self::assertSame('{"type":"webauthn.create","challenge":"'.self::CHALLENGE.'","origin":"http://localhost","crossOrigin":false}', $clientData);
        self::assertIsString($object['attStmt']['sig']);
        self::assertTrue(PublicKey::fromCose($device->coseKey())->verify($object['authData'].hash('sha256', $clientData, true), $object['attStmt']['sig']));

        $data = AuthenticatorData::parse($object['authData']);
        self::assertSame(str_repeat("\x07", 16), $data->aaguid);
        self::assertSame(0x5D, $data->flags);
        self::assertSame(hash('sha256', 'localhost', true), $data->rpIdHash);

        $other = Cbor::decode($this->bytes($this->decode($device->register(self::CHALLENGE, 'tpm'))['response']['attestationObject']));
        self::assertIsArray($other);
        self::assertSame('tpm', $other['fmt']);
    }

    public function testEachSignInVerifiesWithItsCounter(): void
    {
        $device = new Device();
        $key = PublicKey::fromCose($device->coseKey());
        $verifier = new Verifier('example.com', ['https://example.com']);

        $json = $this->decode($device->sign(self::CHALLENGE, 'user-1'));
        self::assertSame(1, $device->counter);
        self::assertSame('dXNlci0x', $json['response']['userHandle']);
        self::assertSame(1, $verifier->verifyAssertion($this->bytes($json['response']['clientDataJSON']), $this->bytes($json['response']['authenticatorData']), $this->bytes($json['response']['signature']), self::CHALLENGE, $key, 0)->signCount);

        self::assertArrayNotHasKey('userHandle', $this->decode($device->sign(self::CHALLENGE))['response']);

        [$clientData, $authData, $signature] = $device->assertion(self::CHALLENGE);
        self::assertSame(3, $device->counter);
        self::assertSame(3, $verifier->verifyAssertion($clientData, $authData, $signature, self::CHALLENGE, $key, 2)->signCount);
        self::assertSame('{"type":"webauthn.get","challenge":"'.self::CHALLENGE.'","origin":"https://example.com","crossOrigin":false}', $clientData);
    }

    public function testADeviceWithoutACounterKeepsItAtZero(): void
    {
        $device = new Device(counts: false);
        $device->sign(self::CHALLENGE);
        [, $authData] = $device->assertion(self::CHALLENGE);

        self::assertSame(0, $device->counter);
        self::assertSame(0, AuthenticatorData::parse($authData)->signCount);
    }

    public function testTheParts(): void
    {
        $device = new Device();
        $device->counter = 0x01020304;

        self::assertSame(16, \strlen($device->credentialId));
        self::assertNotSame($device->credentialId, new Device()->credentialId);
        self::assertSame(hash('sha256', 'example.com', true)."\x05\x01\x02\x03\x04", $device->authenticatorData(0x105));
        self::assertSame(hash('sha256', 'example.com', true)."\x41\x01\x02\x03\x04tail", $device->authenticatorData(0x41, 'tail'));
        self::assertSame('{"type":"'.ClientData::CREATE.'","challenge":"c","origin":"https://other.example","crossOrigin":false}', $device->clientData(ClientData::CREATE, 'c', 'https://other.example'));
    }

    /**
     * @return array{id: string, rawId: string, type: string, response: array<string, string>}
     */
    private function decode(string $json): array
    {
        /** @var array{id: string, rawId: string, type: string, response: array<string, string>} */
        return json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
    }

    private function bytes(string $base64url): string
    {
        return (string) base64_decode(strtr($base64url, '-_', '+/'), true);
    }
}
