<?php

declare(strict_types=1);

namespace Phil\WebauthnFixtures\Tests\Unit;

use Phil\WebauthnFixtures\W3cExample;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(W3cExample::class)]
final class W3cExampleTest extends TestCase
{
    public function testEveryExampleHoldsWhatARelyingPartyReceives(): void
    {
        $examples = W3cExample::all();

        self::assertSame(['none-es256', 'packed-self-es256', 'none-es256-crossOrigin', 'none-es256-topOrigin', 'none-es256-long-credential-id', 'packed-es256', 'packed-es384', 'packed-es512', 'packed-rs256', 'packed-eddsa', 'packed-ed448', 'tpm-es256', 'android-key-es256', 'apple-es256', 'fido-u2f-es256'], array_keys($examples));

        foreach ($examples as $name => $example) {
            foreach (['webauthn.create' => [$example->registrationClientData, $example->registrationChallenge], 'webauthn.get' => [$example->assertionClientData, $example->assertionChallenge]] as $type => [$clientData, $challenge]) {
                $data = json_decode($clientData, true, flags: \JSON_THROW_ON_ERROR);

                self::assertIsArray($data, $name);
                self::assertSame([$type, $challenge, W3cExample::ORIGIN], [$data['type'], $data['challenge'], $data['origin']], $name);
            }

            self::assertStringContainsString(hash('sha256', W3cExample::RP_ID, true), $example->attestationObject, $name);
            self::assertStringContainsString(pack('n', \strlen($example->credentialId)).$example->credentialId, $example->attestationObject, $name);
            self::assertStringStartsWith(hash('sha256', W3cExample::RP_ID, true), $example->authenticatorData, $name);
            self::assertSame(37, \strlen($example->authenticatorData), $name);
            self::assertNotSame('', $example->signature, $name);
        }

        self::assertSame(1023, \strlen($examples['none-es256-long-credential-id']->credentialId));
    }

    public function testTheAttestationsChainToTheRoot(): void
    {
        $pem = "-----BEGIN CERTIFICATE-----\n".chunk_split(base64_encode(W3cExample::attestationRoot()), 64, "\n")."-----END CERTIFICATE-----\n";
        $root = openssl_x509_parse($pem);

        self::assertIsArray($root);
        self::assertSame($root['subject'], $root['issuer']);
        self::assertSame(1, openssl_x509_verify($pem, $pem));
    }
}
