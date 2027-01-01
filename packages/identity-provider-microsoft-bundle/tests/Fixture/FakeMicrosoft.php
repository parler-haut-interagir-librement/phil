<?php

declare(strict_types=1);

namespace Phil\IdentityProviderMicrosoftBundle\Tests\Fixture;

use OpenSSLAsymmetricKey;
use Phil\IdentityProviderMicrosoftBundle\Infrastructure\Http\SafeHttpTransport;
use Phil\SafeHttp\SafeHttpClient;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * A local Microsoft, without a network: its discovery documents, a key set
 * of an RSA key made for the tests, a token endpoint that answers with the ID token the test chose, and the requests
 * it received. The host names are pinned to public addresses of the documentation range, so nothing is resolved.
 */
final class FakeMicrosoft
{
    public const string CLIENT_ID = '11112222-bbbb-3333-cccc-4444dddd5555';

    public const string CLIENT_SECRET = 'a test secret';

    public const string TENANT = 'aaaabbbb-0000-cccc-1111-dddd2222eeee';

    public const string OBJECT = '690222be-ff1a-4d56-abd1-7e4f7d38e474';

    public const string KEY_ID = 'test-key-1';

    /** 2026-11-20 12:00:00 UTC, the time of every test. */
    public const int NOW = 1_795_176_000;

    public const string HOST = 'https://login.microsoftonline.com/';

    public const string DISCOVERY = self::HOST.'common/v2.0/.well-known/openid-configuration';

    public const string TOKEN = self::HOST.'common/oauth2/v2.0/token';

    public const string JWKS = self::HOST.'common/discovery/v2.0/keys';

    public const array RESOLVE = ['login.microsoftonline.com' => '93.184.215.14'];

    private static ?OpenSSLAsymmetricKey $key = null;

    private static ?OpenSSLAsymmetricKey $otherKey = null;

    /** @var list<array{method: string, url: string, headers: list<string>, body: string}> */
    public array $requests = [];

    /** @var array<string, MockResponse> answers that replace those of an address */
    public array $answers = [];

    /** What the key set says of its key; nothing when null. */
    public ?string $keyIssuer = self::HOST.'{tenantid}/v2.0';

    /** @var list<array<string, string>> what the key set publishes after its key */
    public array $moreKeys = [];

    /** The ID token the token endpoint answers with; none when null. */
    public ?string $idToken = null;

    public function transport(): SafeHttpTransport
    {
        return new SafeHttpTransport(new SafeHttpClient(new MockHttpClient($this->respond(...)), SafeHttpTransport::limits(), self::RESOLVE));
    }

    /**
     * The claims of an ID token Microsoft would sign for the nonce, at `NOW`.
     *
     * @param array<string, mixed> $overrides claims added or replaced; a null value removes the claim
     *
     * @return array<string, mixed>
     */
    public static function claims(string $nonce, array $overrides = []): array
    {
        $claims = [
            'iss' => self::HOST.self::TENANT.'/v2.0',
            'aud' => self::CLIENT_ID,
            'sub' => 'HKZpfaHyWadeOouYlitjrI-KffTm222X5rrV3xDqfKQ',
            'tid' => self::TENANT,
            'oid' => self::OBJECT,
            'email' => 'ada@example.com',
            'nonce' => $nonce,
            'name' => 'Ada Lovelace',
            'iat' => self::NOW,
            'exp' => self::NOW + 3600,
        ];

        return array_filter(array_replace($claims, $overrides), static fn (mixed $value): bool => null !== $value);
    }

    /**
     * A token in the compact form, signed RS256 with the key of the key set — or with another key.
     *
     * @param array<string, mixed> $claims
     * @param array<string, mixed> $header members of the protected header, added or replaced; a null value removes one
     */
    public static function sign(array $claims, array $header = [], bool $otherKey = false): string
    {
        $input = self::encode(json_encode(array_filter(array_replace(['alg' => 'RS256', 'kid' => self::KEY_ID, 'typ' => 'JWT'], $header), static fn (mixed $value): bool => null !== $value), \JSON_THROW_ON_ERROR))
            .'.'.self::encode(json_encode($claims, \JSON_THROW_ON_ERROR));

        if (!openssl_sign($input, $signature, $otherKey ? self::otherKey() : self::key(), \OPENSSL_ALGO_SHA256) || !\is_string($signature)) {
            throw new RuntimeException('The test token could not be signed.');
        }

        return $input.'.'.self::encode($signature);
    }

    /**
     * @return array{keys: list<array<string, string>>}
     */
    public function jwks(): array
    {
        return ['keys' => [self::publicKey(self::KEY_ID, $this->keyIssuer), ...$this->moreKeys]];
    }

    /**
     * The key the tokens are signed with, or the other one, as Microsoft publishes it.
     *
     * @return array<string, string>
     */
    public static function publicKey(string $id, ?string $issuer, bool $otherKey = false): array
    {
        $details = openssl_pkey_get_details($otherKey ? self::otherKey() : self::key());

        $modulus = \is_array($details) && \is_array($details['rsa'] ?? null) ? $details['rsa']['n'] ?? null : null;
        $exponent = \is_array($details) && \is_array($details['rsa'] ?? null) ? $details['rsa']['e'] ?? null : null;

        if (!\is_string($modulus) || !\is_string($exponent)) {
            throw new RuntimeException('The test key has no RSA details.');
        }

        return array_filter([
            'kty' => 'RSA',
            'use' => 'sig',
            'alg' => 'RS256',
            'kid' => $id,
            'n' => self::encode($modulus),
            'e' => self::encode($exponent),
            'issuer' => $issuer,
        ], static fn (?string $value): bool => null !== $value);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function respond(string $method, string $url, array $options): MockResponse
    {
        $headers = $options['headers'] ?? [];
        $body = $options['body'] ?? '';
        $this->requests[] = [
            'method' => $method,
            'url' => $url,
            'headers' => \is_array($headers) ? array_values(array_filter($headers, \is_string(...))) : [],
            'body' => \is_string($body) ? $body : '',
        ];

        if (isset($this->answers[$url])) {
            return $this->answers[$url];
        }

        // The documents Microsoft publishes for each of its tenants, in the shape it gives them.
        $path = explode('/', substr($url, \strlen(self::HOST)), 2);
        $issuer = match ($path[0]) {
            'common', 'organizations' => '{tenantid}',
            'consumers' => '9188040d-6c67-4c5b-b112-36a304b66dad',
            default => $path[0],
        };

        return match ($path[1] ?? '') {
            'v2.0/.well-known/openid-configuration' => $this->json(json_encode([
                'issuer' => self::HOST.$issuer.'/v2.0',
                'authorization_endpoint' => self::HOST.$path[0].'/oauth2/v2.0/authorize',
                'token_endpoint' => self::HOST.$path[0].'/oauth2/v2.0/token',
                'jwks_uri' => self::HOST.$path[0].'/discovery/v2.0/keys',
            ], \JSON_THROW_ON_ERROR)),
            'discovery/v2.0/keys' => $this->json(json_encode($this->jwks(), \JSON_THROW_ON_ERROR)),
            'oauth2/v2.0/token' => $this->json(json_encode(array_filter(['access_token' => 'an-access-token', 'token_type' => 'Bearer', 'id_token' => $this->idToken], static fn (?string $value): bool => null !== $value), \JSON_THROW_ON_ERROR)),
            default => new MockResponse('{"error":"not_found"}', ['http_code' => 404, 'response_headers' => ['content-type: application/json']]),
        };
    }

    private function json(string $body): MockResponse
    {
        return new MockResponse($body, ['response_headers' => ['content-type: application/json; charset=utf-8', 'cache-control: public, max-age=3600']]);
    }

    private static function encode(string $bytes): string
    {
        return sodium_bin2base64($bytes, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }

    private static function key(): OpenSSLAsymmetricKey
    {
        return self::$key ??= self::newKey();
    }

    private static function otherKey(): OpenSSLAsymmetricKey
    {
        return self::$otherKey ??= self::newKey();
    }

    private static function newKey(): OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_new(['private_key_type' => \OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);

        if (!$key instanceof OpenSSLAsymmetricKey) {
            throw new RuntimeException('The test key could not be made.');
        }

        return $key;
    }
}
