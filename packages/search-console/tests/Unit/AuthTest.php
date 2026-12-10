<?php

declare(strict_types=1);

namespace Phil\SearchConsole\Tests\Unit;

use LogicException;
use OpenSSLAsymmetricKey;
use Phil\SafeHttp\Exception\FetchFailed;
use Phil\SafeHttp\SafeHttpClient;
use Phil\SearchConsole\Auth\GoogleTokens;
use Phil\SearchConsole\Auth\RefreshToken;
use Phil\SearchConsole\Auth\ServiceAccount;
use Phil\SearchConsole\Auth\StaticAccessToken;
use Phil\SearchConsole\Exception\InvalidCredentials;
use Phil\SearchConsole\Exception\TokenRefused;
use Phil\SearchConsole\Exception\Unreachable;
use Phil\SearchConsole\Exception\UnreadableAnswer;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(GoogleTokens::class)]
#[CoversClass(RefreshToken::class)]
#[CoversClass(ServiceAccount::class)]
#[CoversClass(StaticAccessToken::class)]
#[CoversClass(TokenRefused::class)]
final class AuthTest extends TestCase
{
    private const array RESOLVE = ['oauth2.googleapis.com' => '93.184.215.22'];

    private static ?string $pem = null;

    /** @var list<array{method: string, url: string, options: array<array-key, mixed>}> */
    private array $requests = [];

    public function testAStaticTokenIsGivenAsItIs(): void
    {
        $token = new StaticAccessToken('ya29.a0-token_~+/=');

        self::assertSame('ya29.a0-token_~+/=', $token->accessToken());
        self::assertSame(['token' => '(hidden)'], $token->__debugInfo());
        self::assertStringNotContainsString('ya29', print_r($token, true));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notTokens(): iterable
    {
        yield 'empty' => [''];
        yield 'a space' => ['ya29 token'];
        yield 'a line' => ["ya29\r\nX-Injected: 1"];
        yield 'too long' => [str_repeat('a', 4097)];
        yield 'not ASCII' => ['jéton'];
    }

    #[DataProvider('notTokens')]
    public function testWhatIsNoTokenIsRefused(string $token): void
    {
        $this->expectException(InvalidCredentials::class);
        $this->expectExceptionMessageIsOrContains('An access token is 1 to 4,096 visible ASCII characters.');

        new StaticAccessToken($token);
    }

    public function testATokenMayHoldFourThousandCharacters(): void
    {
        self::assertTrue(GoogleTokens::isToken(str_repeat('~', 4096)));
        self::assertTrue(GoogleTokens::isToken('!'));
    }

    public function testARefreshTokenIsPostedWithItsClient(): void
    {
        $grant = new RefreshToken('client.apps.googleusercontent.com', 'GOCSPX-secret', '1//refresh');

        self::assertSame(['grant_type' => 'refresh_token', 'client_id' => 'client.apps.googleusercontent.com', 'client_secret' => 'GOCSPX-secret', 'refresh_token' => '1//refresh'], $grant->tokenRequest(0));
        self::assertSame(['clientId' => 'client.apps.googleusercontent.com', 'clientSecret' => '(hidden)', 'refreshToken' => '(hidden)'], $grant->__debugInfo());
    }

    public function testARefreshTokenIsNeverSerialized(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains("A refresh token is not serialized: store it encrypted, by the application's means.");

        serialize(new RefreshToken('client', 'secret', 'token'));
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function badClients(): iterable
    {
        yield 'no client' => ['', 'secret', 'token', 'The client id is 1 to 4,096 visible ASCII characters.'];
        yield 'no secret' => ['client', 'a b', 'token', 'The client secret is 1 to 4,096 visible ASCII characters.'];
        yield 'no token' => ['client', 'secret', "t\n", 'The refresh token is 1 to 4,096 visible ASCII characters.'];
    }

    #[DataProvider('badClients')]
    public function testAnIncompleteClientIsRefused(string $client, string $secret, string $token, string $message): void
    {
        $this->expectException(InvalidCredentials::class);
        $this->expectExceptionMessageIsOrContains($message);

        new RefreshToken($client, $secret, $token);
    }

    public function testAServiceAccountSignsItsAssertionWithItsKey(): void
    {
        $account = ServiceAccount::fromJson(self::key());

        self::assertSame('reader@project.iam.gserviceaccount.com', $account->clientEmail);
        $assertion = $account->assertion(1_764_900_000);
        [$header, $claims, $signature] = explode('.', $assertion);

        self::assertSame(['alg' => 'RS256', 'typ' => 'JWT', 'kid' => '0123abcd'], $this->decode($header));
        self::assertSame(['iss' => 'reader@project.iam.gserviceaccount.com', 'scope' => 'https://www.googleapis.com/auth/webmasters.readonly', 'aud' => 'https://oauth2.googleapis.com/token', 'iat' => 1_764_900_000, 'exp' => 1_764_903_600], $this->decode($claims));
        self::assertStringNotContainsString('=', $assertion);
        self::assertStringNotContainsString('\\/', (string) base64_decode(strtr($claims, '-_', '+/'), true));

        $public = openssl_pkey_get_details(self::privateKey());
        \assert(\is_array($public) && \is_string($public['key']));
        self::assertSame(1, openssl_verify($header.'.'.$claims, (string) base64_decode(strtr($signature, '-_', '+/'), true), $public['key'], \OPENSSL_ALGO_SHA256));

        self::assertSame(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $assertion], $account->tokenRequest(1_764_900_000));
    }

    public function testAServiceAccountMayActForAWorkspaceUserWithoutAKeyId(): void
    {
        $account = ServiceAccount::fromJson(self::key(['private_key_id' => null, 'token_uri' => null]), 'ada@example.com');

        [$header, $claims] = explode('.', $account->assertion(10));

        self::assertSame(['alg' => 'RS256', 'typ' => 'JWT'], $this->decode($header));
        self::assertSame('ada@example.com', $this->decode($claims)['sub']);
        self::assertSame(['clientEmail' => 'reader@project.iam.gserviceaccount.com', 'privateKey' => '(hidden)', 'keyId' => null, 'subject' => 'ada@example.com'], $account->__debugInfo());
        self::assertStringNotContainsString('PRIVATE KEY', print_r($account, true));
    }

    public function testAServiceAccountIsNeverSerialized(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('A service account is not serialized: keep its key where the application keeps secrets.');

        serialize(ServiceAccount::fromJson(self::key()));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function badKeys(): iterable
    {
        yield 'no JSON' => ['{', 'A service account key is a JSON object, as Google gives it.'];
        yield 'too deep' => [self::key(['extra' => self::nested(7)]), 'A service account key is a JSON object, as Google gives it.'];
        yield 'another type' => ['{"type":"authorized_user"}', 'A service account key has "type": "service_account".'];
        yield 'a list' => ['["service_account"]', 'A service account key has "type": "service_account".'];
        yield 'no email' => [self::key(['client_email' => null]), 'A service account key has a "client_email" address.'];
        yield 'not an email' => [self::key(['client_email' => 'reader']), 'A service account key has a "client_email" address.'];
        yield 'an email with a space' => [self::key(['client_email' => 'a b@example.com']), 'A service account key has a "client_email" address.'];
        yield 'an email with a line' => [self::key(['client_email' => "a@example.com\n"]), 'A service account key has a "client_email" address.'];
        yield 'a key id that is no text' => [self::key(['private_key_id' => 12]), 'The "private_key_id" of a service account key is hexadecimal.'];
        yield 'a key id that is not hexadecimal' => [self::key(['private_key_id' => 'xyz']), 'The "private_key_id" of a service account key is hexadecimal.'];
        yield 'a key id ending in hexadecimal' => [self::key(['private_key_id' => 'xyz0']), 'The "private_key_id" of a service account key is hexadecimal.'];
        yield 'a key id with a line' => [self::key(['private_key_id' => "ab\n"]), 'The "private_key_id" of a service account key is hexadecimal.'];
        yield 'another token endpoint' => [self::key(['token_uri' => 'https://attacker.example/token']), 'The "token_uri" of a service account key is https://oauth2.googleapis.com/token.'];
        yield 'no private key' => [self::key(['private_key' => null]), 'The "private_key" of a service account key is an RSA private key of 2,048 bits or more, in PEM.'];
        yield 'a private key that is none' => [self::key(['private_key' => 'secret']), 'The "private_key" of a service account key is an RSA private key of 2,048 bits or more, in PEM.'];
    }

    #[DataProvider('badKeys')]
    public function testABadKeyIsRefusedWithoutItsValues(string $json, string $message): void
    {
        try {
            ServiceAccount::fromJson($json);
            self::fail('The key was read.');
        } catch (InvalidCredentials $invalidCredentials) {
            self::assertSame($message, $invalidCredentials->getMessage());
            self::assertSame(0, $invalidCredentials->getCode());
        }
    }

    public function testAKeyIsReadEightDeep(): void
    {
        self::assertSame('reader@project.iam.gserviceaccount.com', ServiceAccount::fromJson(self::key(['extra' => self::nested(6)]))->clientEmail);
    }

    public function testASubjectThatIsNoEmailIsRefused(): void
    {
        $this->expectException(InvalidCredentials::class);
        $this->expectExceptionMessageIsOrContains('The subject of a delegation is an email address.');

        ServiceAccount::fromJson(self::key(), 'ada');
    }

    public function testAShortOrNonRsaKeyIsRefused(): void
    {
        foreach ([['private_key_type' => \OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 1024], ['private_key_type' => \OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']] as $options) {
            $key = openssl_pkey_new($options);
            $this->assertInstanceOf(OpenSSLAsymmetricKey::class, $key);
            openssl_pkey_export($key, $pem);
            \assert(\is_string($pem));

            try {
                ServiceAccount::fromJson(self::key(['private_key' => $pem]));
                self::fail('The key was read.');
            } catch (InvalidCredentials $refused) {
                self::assertSame('The "private_key" of a service account key is an RSA private key of 2,048 bits or more, in PEM.', $refused->getMessage());
            }
        }
    }

    public function testATokenIsAskedForAndKeptUntilAMinuteBeforeItExpires(): void
    {
        $clock = new MockClock('2026-12-05 12:00:00 UTC');
        $tokens = $this->tokens(new RefreshToken('client', 'secret', '1//refresh'), $clock, $this->token('ya29.first', 3600), $this->token('ya29.second', 3600));

        self::assertSame('ya29.first', $tokens->accessToken());
        self::assertSame('POST', $this->requests[0]['method']);
        self::assertSame('https://oauth2.googleapis.com/token', $this->requests[0]['url']);
        self::assertSame('grant_type=refresh_token&client_id=client&client_secret=secret&refresh_token=1%2F%2Frefresh', $this->requests[0]['options']['body']);
        self::assertContains('Content-Type: application/x-www-form-urlencoded', $this->headers(0));
        self::assertContains('Accept: application/json', $this->headers(0));

        $clock->sleep(3539);
        self::assertSame('ya29.first', $tokens->accessToken());
        self::assertSame(1, $this->sent());

        $clock->sleep(1);
        self::assertSame('ya29.second', $tokens->accessToken());
        self::assertSame(2, $this->sent());
    }

    public function testAForgottenTokenIsAskedForAgain(): void
    {
        $tokens = $this->tokens(new RefreshToken('client', 'secret', 'refresh'), new MockClock(), $this->token('ya29.first', 3600), $this->token('ya29.second', 3600));

        self::assertSame('ya29.first', $tokens->accessToken());
        $tokens->forget();
        self::assertSame('ya29.second', $tokens->accessToken());
    }

    public function testATokenWithoutLifetimeLastsAnHourAndNoneMoreThanADay(): void
    {
        $clock = new MockClock('2026-12-05 12:00:00 UTC');
        $tokens = $this->tokens(new RefreshToken('client', 'secret', 'refresh'), $clock, self::json(['access_token' => 'ya29.first']), $this->token('ya29.second', 10 ** 9), $this->token('ya29.third', 60));

        self::assertSame('ya29.first', $tokens->accessToken());
        $clock->sleep(3539);
        self::assertSame('ya29.first', $tokens->accessToken());
        $clock->sleep(1);
        self::assertSame('ya29.second', $tokens->accessToken());
        $clock->sleep(86_339);
        self::assertSame('ya29.second', $tokens->accessToken());
        $clock->sleep(1);
        self::assertSame('ya29.third', $tokens->accessToken());
        // A token of a minute is asked for again at once.
        self::assertSame('ya29.first', $this->tokens(new RefreshToken('client', 'secret', 'refresh'), $clock, $this->token('ya29.first', 60), $this->token('ya29.first', 60))->accessToken());
    }

    public function testAServiceAccountPostsItsAssertion(): void
    {
        $tokens = $this->tokens(ServiceAccount::fromJson(self::key()), new MockClock('@1764900000'), $this->token('ya29.account', 3600));

        self::assertSame('ya29.account', $tokens->accessToken());
        parse_str($this->body(0), $form);
        self::assertSame('urn:ietf:params:oauth:grant-type:jwt-bearer', $form['grant_type'] ?? null);
        self::assertSame(ServiceAccount::fromJson(self::key())->assertion(1_764_900_000), $form['assertion'] ?? null);
    }

    public function testTheLimitsOfATokenRequest(): void
    {
        $limits = GoogleTokens::limits();

        self::assertSame(10.0, $limits->timeout);
        self::assertSame(20.0, $limits->maxDuration);
        self::assertSame(65_536, $limits->maxBytes);
        self::assertSame(0, $limits->maxRedirects);
        self::assertSame('PhilSearchConsole/0.1', $limits->userAgent);
    }

    public function testARevokedGrantIsRefusedWithItsCodeOnly(): void
    {
        $tokens = $this->tokens(new RefreshToken('client', 'secret', 'refresh'), new MockClock(), new MockResponse('{"error":"invalid_grant","error_description":"Token has been expired or revoked: refresh"}', ['http_code' => 400]));

        try {
            $tokens->accessToken();
            self::fail('A token was given.');
        } catch (TokenRefused $tokenRefused) {
            self::assertSame('Google refused an access token with status 400 (invalid_grant).', $tokenRefused->getMessage());
            self::assertSame(400, $tokenRefused->status);
            self::assertSame(400, $tokenRefused->getCode());
            self::assertSame('invalid_grant', $tokenRefused->error);
            self::assertTrue($tokenRefused->isGrantRevoked());
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusalsWithoutCode(): iterable
    {
        yield 'no JSON' => ['Bad Request'];
        yield 'an error object' => ['{"error":{"code":401}}'];
        yield 'a code of another shape' => ['{"error":"Invalid Grant"}'];
        yield 'no error' => ['{}'];
    }

    #[DataProvider('refusalsWithoutCode')]
    public function testARefusalWithoutCodeIsRefusedAllTheSame(string $body): void
    {
        $tokens = $this->tokens(new RefreshToken('client', 'secret', 'refresh'), new MockClock(), new MockResponse($body, ['http_code' => 401]));

        try {
            $tokens->accessToken();
            self::fail('A token was given.');
        } catch (TokenRefused $tokenRefused) {
            self::assertSame('Google refused an access token with status 401.', $tokenRefused->getMessage());
            self::assertNull($tokenRefused->error);
            self::assertFalse($tokenRefused->isGrantRevoked());
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function codesOfAnotherShape(): iterable
    {
        yield 'text before' => ['x invalid_grant'];
        yield 'text after' => ['invalid_grant x'];
        yield 'a line after' => ["invalid_grant\n"];
    }

    #[DataProvider('codesOfAnotherShape')]
    public function testACodeOfAnotherShapeIsNotKept(string $error): void
    {
        $refused = TokenRefused::answered(400, $error);

        self::assertNull($refused->error);
        self::assertSame('Google refused an access token with status 400.', $refused->getMessage());
    }

    public function testATokenEndpointThatDoesNotAnswerIsUnreachable(): void
    {
        $tokens = $this->tokens(new RefreshToken('client', 'secret', 'refresh'), new MockClock(), new MockResponse('', ['error' => 'timeout']));

        try {
            $tokens->accessToken();
            self::fail('A token was given.');
        } catch (Unreachable $unreachable) {
            self::assertSame('Google did not answer the request to https://oauth2.googleapis.com/token.', $unreachable->getMessage());
            self::assertSame(0, $unreachable->getCode());
            self::assertInstanceOf(FetchFailed::class, $unreachable->getPrevious());
        }
    }

    /**
     * @return iterable<string, array{MockResponse, string}>
     */
    public static function unreadableTokens(): iterable
    {
        yield 'cut' => [new MockResponse(str_repeat(' ', 70_000).'{}', ['response_headers' => ['content-type' => 'application/json']]), 'The answer to https://oauth2.googleapis.com/token cannot be read: it is longer than the limits.'];
        yield 'no token' => [self::json(['token_type' => 'Bearer']), 'The answer to https://oauth2.googleapis.com/token cannot be read: "access_token" is not text.'];
        yield 'a token with a line' => [self::json(['access_token' => "ya29\r\nX: 1"]), 'The answer to https://oauth2.googleapis.com/token cannot be read: "access_token" is not a token.'];
        yield 'a lifetime that is none' => [self::json(['access_token' => 'ya29', 'expires_in' => -5]), 'The answer to https://oauth2.googleapis.com/token cannot be read: "expires_in" is not a count.'];
    }

    #[DataProvider('unreadableTokens')]
    public function testAnUnreadableTokenIsRefused(MockResponse $response, string $message): void
    {
        $tokens = $this->tokens(new RefreshToken('client', 'secret', 'refresh'), new MockClock(), $response);

        $this->expectException(UnreadableAnswer::class);
        $this->expectExceptionMessageIsOrContains($message);

        $tokens->accessToken();
    }

    private function tokens(RefreshToken|ServiceAccount $grant, MockClock $clock, MockResponse ...$responses): GoogleTokens
    {
        $responses = array_values($responses);
        $mock = new MockHttpClient(function (string $method, string $url, array $options) use (&$responses): MockResponse {
            $this->requests[] = ['method' => $method, 'url' => $url, 'options' => $options];

            return array_shift($responses) ?? throw new LogicException('No answer is left.');
        });

        return new GoogleTokens(new SafeHttpClient($mock, GoogleTokens::limits(), self::RESOLVE), $grant, $clock);
    }

    private function token(string $token, int $lifetime): MockResponse
    {
        return self::json(['access_token' => $token, 'expires_in' => $lifetime, 'token_type' => 'Bearer']);
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function json(array $body): MockResponse
    {
        return new MockResponse((string) json_encode($body), ['response_headers' => ['content-type' => 'application/json']]);
    }

    private function body(int $request): string
    {
        $body = $this->requests[$request]['options']['body'] ?? null;
        \assert(\is_string($body));

        return $body;
    }

    private function sent(): int
    {
        return \count($this->requests);
    }

    /**
     * @return list<string>
     */
    private function headers(int $request): array
    {
        $headers = $this->requests[$request]['options']['headers'] ?? [];
        \assert(\is_array($headers));

        return array_values(array_filter($headers, \is_string(...)));
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(string $part): array
    {
        $decoded = json_decode((string) base64_decode(strtr($part, '-_', '+/'), true), true);
        \assert(\is_array($decoded));

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    /**
     * Lists inside lists, `$depth` deep: a field of the key at that depth makes the key one deeper.
     *
     * @return list<mixed>
     */
    private static function nested(int $depth): array
    {
        $value = [];

        for ($level = 1; $level < $depth; ++$level) {
            $value = [$value];
        }

        return $value;
    }

    private static function privateKey(): OpenSSLAsymmetricKey
    {
        if (null === self::$pem) {
            $key = openssl_pkey_new(['private_key_type' => \OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
            Assert::assertInstanceOf(OpenSSLAsymmetricKey::class, $key);
            openssl_pkey_export($key, $pem);
            \assert(\is_string($pem));
            self::$pem = $pem;
        }

        $key = openssl_pkey_get_private(self::$pem);
        Assert::assertInstanceOf(OpenSSLAsymmetricKey::class, $key);

        return $key;
    }

    /**
     * A service account key as Google gives it, with fields replaced or, when null, removed.
     *
     * @param array<string, mixed> $replaced
     */
    private static function key(array $replaced = []): string
    {
        self::privateKey();
        $key = array_filter([
            'type' => 'service_account',
            'project_id' => 'project',
            'private_key_id' => '0123abcd',
            'private_key' => self::$pem,
            'client_email' => 'reader@project.iam.gserviceaccount.com',
            'client_id' => '1234567890',
            'token_uri' => 'https://oauth2.googleapis.com/token',
            ...$replaced,
        ], static fn (mixed $value): bool => null !== $value);

        return (string) json_encode($key);
    }
}
