<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Unit\Domain;

use Jose\Component\Core\JWK;
use OpenSSLAsymmetricKey;
use Phil\IdentityProviderBundle\Application\Jose\Jws;
use Phil\IdentityProviderBundle\Application\Jose\PrivateKey;
use Phil\IdentityProviderBundle\Domain\Encoding\Base64Url;
use Phil\IdentityProviderBundle\Domain\Encoding\Der;
use Phil\IdentityProviderBundle\Domain\Exception\InvalidValue;
use Phil\IdentityProviderBundle\Domain\Exception\MalformedInput;
use Phil\IdentityProviderBundle\Domain\Exception\VerificationFailed;
use Phil\IdentityProviderBundle\Domain\Jose\SigningAlgorithm;
use Phil\IdentityProviderBundle\Domain\WebAuthn\RelyingParty;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\Authenticator;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\Cbor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The edges of every bound the readers of the wire formats keep: the byte that is the last one allowed, and the one
 * after it.
 */
#[CoversClass(Der::class)]
#[CoversClass(Jws::class)]
#[CoversClass(PrivateKey::class)]
#[CoversClass(RelyingParty::class)]
final class LimitsTest extends TestCase
{
    public function testATokenIsAtMost8192Characters(): void
    {
        $keys = static fn (): null => null;

        try {
            Jws::decode(str_repeat('a', 8192), $keys);
            self::fail('Accepted.');
        } catch (MalformedInput $malformedInput) {
            self::assertSame('A compact JSON Web Signature has three parts.', $malformedInput->getMessage());
        }

        try {
            Jws::decode(str_repeat('a', 8193), $keys);
            self::fail('Accepted.');
        } catch (MalformedInput $malformedInput) {
            self::assertSame('The token is too long.', $malformedInput->getMessage());
        }
    }

    public function testTheHeaderOfAToken(): void
    {
        $key = PrivateKey::generate(SigningAlgorithm::Ed25519, 'kid-1');
        $header = json_decode(Base64Url::decode(explode('.', Jws::encode(['sub' => 'a'], $key))[0]), true);
        self::assertSame(['alg' => 'Ed25519', 'kid' => 'kid-1', 'typ' => 'JWT'], $header);

        $header = json_decode(Base64Url::decode(explode('.', Jws::encode(['sub' => 'a'], $key, ['typ' => 'at+jwt']))[0]), true);
        self::assertSame(['alg' => 'Ed25519', 'kid' => 'kid-1', 'typ' => 'at+jwt'], $header);
    }

    public function testAClaimIsWrittenWithoutEscapingSlashesNorLetters(): void
    {
        $key = PrivateKey::generate(SigningAlgorithm::Ed25519);
        $payload = Base64Url::decode(explode('.', Jws::encode(['iss' => 'https://example.com/a', 'name' => 'Émile'], $key))[1]);

        self::assertSame('{"iss":"https://example.com/a","name":"Émile"}', $payload);
    }

    public function testTheJsonOfATokenIsAtMost16LevelsDeepAndAnObject(): void
    {
        $secret = sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair());
        $key = PrivateKey::fromMaterial(SigningAlgorithm::Ed25519, 'kid', Base64Url::encode($secret));
        $keys = static fn (string $kid): ?JWK => 'kid' === $kid ? new JWK($key->publicJwk()) : null;
        $token = static function (string $claims) use ($secret): string {
            $input = Base64Url::encode('{"alg":"Ed25519","kid":"kid"}').'.'.Base64Url::encode($claims);

            return $input.'.'.Base64Url::encode(sodium_crypto_sign_detached($input, $secret));
        };

        self::assertIsArray(Jws::decode($token(str_repeat('{"a":', 15).'1'.str_repeat('}', 15)), $keys));
        self::assertSame([], Jws::decode($token('[]'), $keys));

        foreach ([str_repeat('{"a":', 16).'1'.str_repeat('}', 16), '[1]', '"text"'] as $claims) {
            try {
                Jws::decode($token($claims), $keys);
                self::fail('Accepted.');
            } catch (MalformedInput) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testASignatureThatIsNotTheKeysIsRefused(): void
    {
        $key = PrivateKey::generate(SigningAlgorithm::Ed25519, 'kid');
        $other = PrivateKey::generate(SigningAlgorithm::Ed25519, 'kid');

        $this->expectException(VerificationFailed::class);

        Jws::decode(Jws::encode(['a' => 1], $other), static fn (): JWK => new JWK($key->publicJwk()));
    }

    public function testAKeyKeepsTheIdentifierItIsGiven(): void
    {
        self::assertSame('mine', PrivateKey::generate(SigningAlgorithm::ES256, 'mine')->kid);
        self::assertNotSame(PrivateKey::generate(SigningAlgorithm::ES256)->kid, PrivateKey::generate(SigningAlgorithm::ES256)->kid);
    }

    public function testACoordinateWithLeadingZerosIsPaddedBack(): void
    {
        // Two keys of P-256 made for this run: the first coordinate of the first one, the second of the other, 31 bytes
        // long, as one key in 256 has each. No private key is kept in the repository.
        foreach ([$this->shortCoordinateKey('x'), $this->shortCoordinateKey('y')] as $pem) {
            $key = openssl_pkey_get_private($pem);
            self::assertInstanceOf(OpenSSLAsymmetricKey::class, $key);
            $details = openssl_pkey_get_details($key);
            self::assertIsArray($details);
            self::assertIsArray($details['ec']);
            self::assertIsString($details['ec']['x']);
            self::assertIsString($details['ec']['y']);
            self::assertContains(31, [\strlen($details['ec']['x']), \strlen($details['ec']['y'])]);

            $jwk = PrivateKey::fromMaterial(SigningAlgorithm::ES256, 'k', $pem)->publicJwk();
            self::assertSame(32, \strlen(Base64Url::decode($jwk['x'])));
            self::assertSame(32, \strlen(Base64Url::decode($jwk['y'])));
        }
    }

    public function testAKeyOfAnotherTypeIsNotTakenForTheAlgorithm(): void
    {
        $rsa = openssl_pkey_new(['private_key_type' => \OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $this->assertInstanceOf(OpenSSLAsymmetricKey::class, $rsa);
        openssl_pkey_export($rsa, $rsaPem);
        \assert(\is_string($rsaPem));

        foreach ([[SigningAlgorithm::ES256, $rsaPem], [SigningAlgorithm::RS256, $this->ecPem()]] as [$algorithm, $pem]) {
            try {
                PrivateKey::fromMaterial($algorithm, 'k', $pem);
                self::fail('Accepted.');
            } catch (InvalidValue $invalidValue) {
                self::assertSame(\sprintf('The material is not a private key of %s.', $algorithm->value), $invalidValue->getMessage());
            }
        }

        self::assertSame('RS256', PrivateKey::fromMaterial(SigningAlgorithm::RS256, 'k', $rsaPem)->publicJwk()['alg']);
    }

    public function testAnAssertionIsOfTheChallengeAndTheOriginItIsGiven(): void
    {
        $relyingParty = new RelyingParty('example.com', 'Example', ['https://example.com']);
        $authenticator = new Authenticator();
        $coseKey = $authenticator->coseKey();
        [$clientData, $authData, $signature] = $authenticator->assertion('challenge');

        self::assertSame(1, $relyingParty->verifyAssertion($clientData, $authData, $signature, 'challenge', $coseKey, 0)->signCount);

        $this->expectException(VerificationFailed::class);
        $this->expectExceptionMessageIsOrContains('The client data signs another challenge.');

        $relyingParty->verifyAssertion($clientData, $authData, $signature, 'other', $coseKey, 0);
    }

    public function testARegistrationIsOfTheRelyingPartyAndOfAPresentUser(): void
    {
        $relyingParty = new RelyingParty('example.com', 'Example', ['https://example.com']);

        foreach ([
            [new Authenticator(rpId: 'other.example'), 'The response is for another relying party.', $relyingParty],
            [new Authenticator(flags: 0x00), 'The user was not present.', $relyingParty],
            [new Authenticator(flags: 0x01), 'The user was not verified.', new RelyingParty('example.com', 'Example', ['https://example.com'], true)],
        ] as [$authenticator, $message, $party]) {
            $response = json_decode($authenticator->register('challenge'), true);
            self::assertIsArray($response);
            self::assertIsArray($response['response']);
            self::assertIsString($response['response']['clientDataJSON']);
            self::assertIsString($response['response']['attestationObject']);
            $clientData = Base64Url::decode($response['response']['clientDataJSON']);
            $attestation = Base64Url::decode($response['response']['attestationObject']);

            try {
                $party->verifyRegistration($clientData, $attestation, 'challenge');
                self::fail($message);
            } catch (VerificationFailed $verificationFailed) {
                self::assertSame($message, $verificationFailed->getMessage());
            }
        }
    }

    public function testAnAttestationObjectIsAtMost16384Bytes(): void
    {
        $relyingParty = new RelyingParty('example.com', 'Example', ['https://example.com']);
        $clientData = new Authenticator()->clientData('webauthn.create', 'challenge');

        foreach ([[RelyingParty::MAX_ATTESTATION_OBJECT, 'The CBOR item is followed by more bytes.'], [RelyingParty::MAX_ATTESTATION_OBJECT + 1, 'The attestation object is too long.']] as [$length, $message]) {
            try {
                $relyingParty->verifyRegistration($clientData, "\x00".str_repeat("\x00", $length - 1), 'challenge');
                self::fail($message);
            } catch (MalformedInput $malformedInput) {
                self::assertSame($message, $malformedInput->getMessage());
            }
        }
    }

    public function testARegistrationWithoutACredentialIsRefused(): void
    {
        $relyingParty = new RelyingParty('example.com', 'Example', ['https://example.com']);
        $authenticator = new Authenticator();
        $authData = hash('sha256', 'example.com', true)."\x01\x00\x00\x00\x00";
        $attestation = Cbor::encode(['fmt' => 'none', 'attStmt' => [], 'authData' => Cbor::bytes($authData)]);

        $this->expectException(VerificationFailed::class);
        $this->expectExceptionMessageIsOrContains('The registration carries no credential.');

        $relyingParty->verifyRegistration($authenticator->clientData('webauthn.create', 'challenge'), $attestation, 'challenge');
    }

    public function testTheOptionsOfASignInListTheCredentialsAllowed(): void
    {
        $options = new RelyingParty('example.com', 'Example', ['https://example.com'])->requestOptions('challenge', ['a', 'b']);

        self::assertSame([['type' => 'public-key', 'id' => 'a'], ['type' => 'public-key', 'id' => 'b']], $options['allowCredentials']);
    }

    /**
     * A new key of P-256 whose coordinate, as OpenSSL gives it, is 31 bytes long: its first byte is zero.
     *
     * @param 'x'|'y' $coordinate
     */
    private function shortCoordinateKey(string $coordinate): string
    {
        for ($try = 0; $try < 20_000; ++$try) {
            $key = openssl_pkey_new(['private_key_type' => \OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
            $details = $key instanceof OpenSSLAsymmetricKey ? openssl_pkey_get_details($key) : false;

            if ($key instanceof OpenSSLAsymmetricKey && \is_array($details) && \is_array($details['ec'] ?? null) && \is_string($details['ec'][$coordinate] ?? null) && 31 === \strlen($details['ec'][$coordinate])) {
                openssl_pkey_export($key, $pem);
                \assert(\is_string($pem));

                return $pem;
            }
        }

        self::fail('No key with a short coordinate in 20,000.');
    }

    private function ecPem(): string
    {
        $key = openssl_pkey_new(['private_key_type' => \OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $this->assertInstanceOf(OpenSSLAsymmetricKey::class, $key);
        openssl_pkey_export($key, $pem);
        \assert(\is_string($pem));

        return $pem;
    }
}
