<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Tests\Fixture;

use OpenSSLAsymmetricKey;
use Phil\IdentityProviderAppleBundle\Infrastructure\Http\SafeHttpTransport;
use Phil\SafeHttp\SafeHttpClient;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * A local Apple, without a network: its discovery document — a fixture shaped as Apple publishes it —, a key set of an
 * RSA key made for the tests, a token endpoint that answers with the ID token the test chose, a team key on P-256, and
 * the requests it received. The host name is pinned to a public address of the documentation range, so nothing is
 * resolved.
 */
final class FakeApple
{
    public const string SERVICES_ID = 'com.example.web';

    public const string TEAM_ID = 'ABCDE12345';

    public const string KEY_ID = 'FGHIJ67890';

    public const string SUBJECT = '001234.0123456789abcdef0123456789abcdef.0123';

    public const string SIGNING_KEY_ID = 'apple-test-key-1';

    /** 2026-11-20 12:00:00 UTC, the time of every test. */
    public const int NOW = 1_795_176_000;

    public const string DISCOVERY = 'https://appleid.apple.com/.well-known/openid-configuration';

    public const string KEYS = 'https://appleid.apple.com/auth/keys';

    public const string TOKEN = 'https://appleid.apple.com/auth/token';

    public const array RESOLVE = ['appleid.apple.com' => '93.184.215.14'];

    private static ?OpenSSLAsymmetricKey $key = null;

    private static ?OpenSSLAsymmetricKey $otherKey = null;

    private static ?string $teamKey = null;

    /** @var list<array{method: string, url: string, headers: list<string>, body: string}> */
    public array $requests = [];

    /** @var array<string, MockResponse> answers that replace those of an address */
    public array $answers = [];

    /** The ID token the token endpoint answers with; none when null. */
    public ?string $idToken = null;

    public function transport(): SafeHttpTransport
    {
        return new SafeHttpTransport(new SafeHttpClient(new MockHttpClient($this->respond(...)), SafeHttpTransport::limits(), self::RESOLVE));
    }

    /**
     * The requests made to an address.
     *
     * @return list<array{method: string, url: string, headers: list<string>, body: string}>
     */
    public function requestsTo(string $url): array
    {
        return array_values(array_filter($this->requests, static fn (array $request): bool => $url === $request['url']));
    }

    /**
     * The claims of an ID token Apple would sign for the nonce, at `NOW`.
     *
     * @param array<string, mixed> $overrides claims added or replaced; a null value removes the claim
     *
     * @return array<string, mixed>
     */
    public static function claims(string $nonce, array $overrides = []): array
    {
        $claims = [
            'iss' => 'https://appleid.apple.com',
            'aud' => self::SERVICES_ID,
            'exp' => self::NOW + 600,
            'iat' => self::NOW,
            'sub' => self::SUBJECT,
            'nonce' => $nonce,
            'nonce_supported' => true,
            'email' => 'x7k2q9@privaterelay.appleid.com',
            'email_verified' => 'true',
            'is_private_email' => 'true',
            'auth_time' => self::NOW,
        ];

        return array_filter(array_replace($claims, $overrides), static fn (mixed $value): bool => null !== $value);
    }

    /**
     * A token in the compact form, signed RS256 with the key of the key set — or with another key.
     *
     * @param array<array-key, mixed> $claims
     * @param array<string, mixed>    $header more of the protected header; a null value removes a member
     */
    public static function sign(array $claims, array $header = [], bool $otherKey = false): string
    {
        return self::signRaw(json_encode($claims, \JSON_THROW_ON_ERROR), $header, $otherKey);
    }

    /**
     * A token of this payload, whatever it holds, signed RS256 with the key of the key set — or with another key.
     *
     * @param array<string, mixed> $header more of the protected header; a null value removes a member
     */
    public static function signRaw(string $payload, array $header = [], bool $otherKey = false): string
    {
        $header = array_filter(array_replace(['alg' => 'RS256', 'kid' => self::SIGNING_KEY_ID], $header), static fn (mixed $value): bool => null !== $value);
        $input = self::encode(json_encode($header, \JSON_THROW_ON_ERROR)).'.'.self::encode($payload);

        if (!openssl_sign($input, $signature, $otherKey ? self::otherKey() : self::key(), \OPENSSL_ALGO_SHA256) || !\is_string($signature)) {
            throw new RuntimeException('The test token could not be signed.');
        }

        return $input.'.'.self::encode($signature);
    }

    /**
     * @return array{keys: list<array<string, string>>}
     */
    public static function jwks(string $kid = self::SIGNING_KEY_ID): array
    {
        $details = openssl_pkey_get_details(self::key());
        $rsa = \is_array($details) && \is_array($details['rsa'] ?? null) ? $details['rsa'] : [];

        if (!\is_string($rsa['n'] ?? null) || !\is_string($rsa['e'] ?? null)) {
            throw new RuntimeException('The test key has no RSA details.');
        }

        return ['keys' => [[
            'kty' => 'RSA',
            'use' => 'sig',
            'alg' => 'RS256',
            'kid' => $kid,
            'n' => self::encode($rsa['n']),
            'e' => self::encode($rsa['e']),
        ]]];
    }

    /**
     * The PEM of a team key on P-256, as Apple hands it over in a `.p8` file.
     */
    public static function teamKey(): string
    {
        if (null === self::$teamKey) {
            $key = openssl_pkey_new(['private_key_type' => \OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);

            if (!$key instanceof OpenSSLAsymmetricKey || !openssl_pkey_export($key, $pem) || !\is_string($pem)) {
                throw new RuntimeException('The test team key could not be made.');
            }

            self::$teamKey = $pem;
        }

        return self::$teamKey;
    }

    /**
     * Whether an ES256 signature in the JWS form holds for the input under the team key.
     */
    public static function teamKeySigned(string $input, string $signature): bool
    {
        $key = openssl_pkey_get_private(self::teamKey());

        if (!$key instanceof OpenSSLAsymmetricKey || 64 !== \strlen($signature)) {
            return false;
        }

        $details = openssl_pkey_get_details($key);
        $public = \is_array($details) && \is_string($details['key'] ?? null) ? $details['key'] : '';

        return 1 === openssl_verify($input, self::der(substr($signature, 0, 32), substr($signature, 32)), $public, \OPENSSL_ALGO_SHA256);
    }

    /**
     * An ECDSA signature in the DER form, from R and S.
     */
    public static function der(string $r, string $s): string
    {
        $integer = static function (string $bytes): string {
            $bytes = ltrim($bytes, "\x00");
            $bytes = '' === $bytes || \ord($bytes[0]) > 0x7F ? "\x00".$bytes : $bytes;

            return "\x02".pack('C', \strlen($bytes)).$bytes;
        };
        $sequence = $integer($r).$integer($s);

        return "\x30".pack('C', \strlen($sequence)).$sequence;
    }

    public static function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__.'/'.$name);
    }

    public static function encode(string $bytes): string
    {
        return sodium_bin2base64($bytes, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }

    public static function json(string $body, int $status = 200): MockResponse
    {
        return new MockResponse($body, ['http_code' => $status, 'response_headers' => ['content-type: application/json;charset=UTF-8']]);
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

        return $this->answers[$url] ?? match ($url) {
            self::DISCOVERY => self::json(self::fixture('apple-openid-configuration.json')),
            self::KEYS => self::json(json_encode(self::jwks(), \JSON_THROW_ON_ERROR)),
            self::TOKEN => self::json(json_encode(array_filter([
                'access_token' => 'a-test-access-token',
                'token_type' => 'Bearer',
                'expires_in' => 3600,
                'refresh_token' => 'a-test-refresh-token',
                'id_token' => $this->idToken,
            ], static fn (mixed $value): bool => null !== $value), \JSON_THROW_ON_ERROR)),
            default => self::json('{"error":"not_found"}', 404),
        };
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
