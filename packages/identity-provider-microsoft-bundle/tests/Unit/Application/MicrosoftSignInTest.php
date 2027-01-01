<?php

declare(strict_types=1);

namespace Phil\IdentityProviderMicrosoftBundle\Tests\Unit\Application;

use Phil\IdentityProviderBundle\Application\Exception\Refused;
use Phil\IdentityProviderMicrosoftBundle\Application\MicrosoftClaims;
use Phil\IdentityProviderMicrosoftBundle\Application\MicrosoftRedirect;
use Phil\IdentityProviderMicrosoftBundle\Application\MicrosoftSettings;
use Phil\IdentityProviderMicrosoftBundle\Application\MicrosoftSignIn;
use Phil\IdentityProviderMicrosoftBundle\Application\SignInAttempt;
use Phil\IdentityProviderMicrosoftBundle\Application\SignInAttempts;
use Phil\IdentityProviderMicrosoftBundle\Infrastructure\Cache\MicrosoftSigningKeys;
use Phil\IdentityProviderMicrosoftBundle\Infrastructure\DependencyInjection\MicrosoftServices;
use Phil\IdentityProviderMicrosoftBundle\Infrastructure\Federation\MicrosoftProvider;
use Phil\IdentityProviderMicrosoftBundle\Tests\Fixture\FakeMicrosoft;
use Phil\IdentityProviderMicrosoftBundle\Tests\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Http\Authenticator\Oidc\OidcClient;
use Symfony\Component\Security\Http\Authenticator\Oidc\OidcIdToken;
use Symfony\Component\Security\Http\Authenticator\Oidc\OidcSignatureVerifier;
use Symfony\Component\Security\Http\OAuth2\ClientAuthentication\ClientSecretBasic;

/**
 * A sign-in against a local Microsoft, without a network.
 */
#[CoversClass(MicrosoftSignIn::class)]
#[CoversClass(MicrosoftClaims::class)]
#[CoversClass(MicrosoftProvider::class)]
#[CoversClass(MicrosoftRedirect::class)]
#[CoversClass(SignInAttempt::class)]
#[CoversClass(MicrosoftSigningKeys::class)]
final class MicrosoftSignInTest extends TestCase
{
    private const string CALLBACK = 'https://example.com/login/with/microsoft/callback';

    private const string OTHER_TENANT = 'bbbbcccc-1111-dddd-2222-eeee3333ffff';

    private FakeMicrosoft $microsoft;

    private MockClock $clock;

    private Session $session;

    private RecordingLogger $logger;

    protected function setUp(): void
    {
        $this->microsoft = new FakeMicrosoft();
        $this->clock = new MockClock('@'.FakeMicrosoft::NOW);
        $this->session = new Session(new MockArraySessionStorage());
        $this->logger = new RecordingLogger();
    }

    public function testTheProviderIsNamed(): void
    {
        $provider = $this->provider();

        self::assertSame(['microsoft', 'Microsoft'], [$provider->name(), $provider->label()]);
        self::assertSame('s', $provider->state($this->request(['state' => 's'])));
        self::assertNull($provider->state($this->request(['state' => ['s']])));
        self::assertNull($provider->state($this->request()));
    }

    public function testTheAuthorizationRequestCarriesAStateANonceAndAPkceChallenge(): void
    {
        $start = $this->provider()->start($this->request(), self::CALLBACK);
        self::assertInstanceOf(RedirectResponse::class, $start->response);
        [$address, $query] = explode('?', $start->response->getTargetUrl(), 2);
        parse_str($query, $sent);
        $held = $this->session->get(SignInAttempts::PREFIX.$start->state);

        self::assertSame('https://login.microsoftonline.com/common/oauth2/v2.0/authorize', $address);
        self::assertStringNotContainsString('+', $query);
        self::assertIsArray($held);
        self::assertIsString($held['code_verifier']);
        self::assertIsString($held['nonce']);
        self::assertSame(FakeMicrosoft::NOW, $held['started_at']);
        self::assertCount(3, array_unique([$start->state, $held['code_verifier'], $held['nonce']]));

        foreach ([$start->state, $held['code_verifier'], $held['nonce']] as $random) {
            self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/D', $random);
        }

        self::assertSame([
            'response_type' => 'code',
            'client_id' => FakeMicrosoft::CLIENT_ID,
            'redirect_uri' => self::CALLBACK,
            'scope' => 'openid profile email',
            'state' => $start->state,
            'nonce' => $held['nonce'],
            'code_challenge' => sodium_bin2base64(hash('sha256', $held['code_verifier'], true), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING),
            'code_challenge_method' => 'S256',
            'response_mode' => 'query',
            'prompt' => 'select_account',
        ], $sent);
    }

    public function testAnAuthorizationEndpointKeepsItsQueryAndMustBeAnAddress(): void
    {
        $this->announce(FakeMicrosoft::HOST.'common/authorize?flow=x');
        $response = $this->provider()->start($this->request(), self::CALLBACK)->response;
        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertStringStartsWith(FakeMicrosoft::HOST.'common/authorize?flow=x&response_type=code&', $response->getTargetUrl());

        $this->session->clear();
        $this->announce('https://exa mple.com/auth');

        try {
            $this->provider()->start($this->request(), self::CALLBACK);
            self::fail('The start went on.');
        } catch (Refused $refused) {
            self::assertSame(['external.failed'], $refused->reasons);
        }

        self::assertSame([], $this->session->all());
    }

    public function testTheIdentityIsTheTenantAndTheObjectAndItsAddressIsNeverVerified(): void
    {
        $provider = $this->provider();
        $state = $this->answer($provider, ['email_verified' => true, 'xms_edov' => true]);
        $held = $this->session->get(SignInAttempts::PREFIX.$state);
        self::assertIsArray($held);

        $identity = $provider->finish($this->request(['state' => $state, 'code' => 'a-code']), 'ignored');

        self::assertSame(
            ['microsoft', FakeMicrosoft::TENANT.':'.FakeMicrosoft::OBJECT, 'ada@example.com', false, null],
            [$identity->provider, $identity->subject, $identity->email, $identity->emailVerified, $identity->displayName],
        );
        self::assertSame([], $this->session->all());
        self::assertSame([], $this->logger->records);
        $token = array_find($this->microsoft->requests, static fn (array $request): bool => str_ends_with($request['url'], '/token'));
        self::assertNotNull($token);
        parse_str($token['body'], $body);
        self::assertSame(['client_id' => FakeMicrosoft::CLIENT_ID, 'grant_type' => 'authorization_code', 'code' => 'a-code', 'redirect_uri' => self::CALLBACK, 'code_verifier' => $held['code_verifier']], $body);

        $this->refused(['state' => $state, 'code' => 'a-code'], 'no sign-in waits for this state');
    }

    #[DataProvider('tenants')]
    public function testTheTenantDecidesWhoSignsIn(string $accepted, string $tenant, bool $holds): void
    {
        $settings = new MicrosoftSettings(FakeMicrosoft::CLIENT_ID, $accepted);
        $state = $this->answer($this->provider($settings), ['tid' => $tenant, 'iss' => FakeMicrosoft::HOST.$tenant.'/v2.0']);

        if ($holds) {
            self::assertSame($tenant.':'.FakeMicrosoft::OBJECT, $this->provider($settings)->finish($this->request(['state' => $state, 'code' => 'c']), self::CALLBACK)->subject);

            return;
        }

        $this->refused(['state' => $state, 'code' => 'c'], 'The account belongs to a tenant that is not accepted.', $settings);
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function tenants(): iterable
    {
        yield 'anyone, personal' => ['common', MicrosoftSettings::CONSUMER_TENANT, true];
        yield 'anyone, work' => ['common', FakeMicrosoft::TENANT, true];
        yield 'organizations, work' => ['organizations', FakeMicrosoft::TENANT, true];
        yield 'organizations, personal' => ['organizations', MicrosoftSettings::CONSUMER_TENANT, false];
        yield 'consumers, personal' => ['consumers', MicrosoftSettings::CONSUMER_TENANT, true];
        yield 'consumers, work' => ['consumers', FakeMicrosoft::TENANT, false];
        yield 'one tenant, its own' => [FakeMicrosoft::TENANT, FakeMicrosoft::TENANT, true];
        yield 'one tenant, another' => [FakeMicrosoft::TENANT, self::OTHER_TENANT, false];
    }

    /**
     * @param array<string, mixed> $claims
     */
    #[DataProvider('badTokens')]
    public function testATokenThatDoesNotHoldIsRefused(array $claims, string $cause): void
    {
        $this->refused(['state' => $this->answer($this->provider(), $claims), 'code' => 'c'], $cause);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function badTokens(): iterable
    {
        yield 'no tenant' => [['tid' => null], 'tenant that is not accepted'];
        yield 'a list for a tenant' => [['tid' => [FakeMicrosoft::TENANT]], 'tenant that is not accepted'];
        yield 'a path for a tenant' => [['tid' => 'common', 'iss' => FakeMicrosoft::HOST.'common/v2.0'], 'tenant that is not accepted'];
        yield 'the issuer of another tenant' => [['iss' => FakeMicrosoft::HOST.self::OTHER_TENANT.'/v2.0'], 'Invalid ID token'];
        yield 'the template for an issuer' => [['iss' => FakeMicrosoft::HOST.'{tenantid}/v2.0'], 'Invalid ID token'];
        yield 'another audience' => [['aud' => 'another'], 'Invalid ID token'];
        yield 'another nonce' => [['nonce' => 'another'], 'nonce does not match'];
        yield 'an ended token' => [['iat' => FakeMicrosoft::NOW - 7200, 'exp' => FakeMicrosoft::NOW - 61], 'Invalid ID token'];
    }

    #[DataProvider('keyIssuers')]
    public function testAKeySignsForItsIssuerOnly(?string $keyIssuer, bool $holds): void
    {
        $this->microsoft->keyIssuer = $keyIssuer;
        $state = $this->answer($this->provider());

        if ($holds) {
            self::assertSame('ada@example.com', $this->provider()->finish($this->request(['state' => $state, 'code' => 'c']), self::CALLBACK)->email);

            return;
        }

        $this->refused(['state' => $state, 'code' => 'c'], 'The key that signed the ID token is not one of its issuer.');
    }

    /**
     * @return iterable<string, array{?string, bool}>
     */
    public static function keyIssuers(): iterable
    {
        yield 'every tenant' => [FakeMicrosoft::HOST.'{tenantid}/v2.0', true];
        yield 'every tenant, in another case' => [FakeMicrosoft::HOST.'{tenantId}/v2.0', true];
        yield 'this tenant' => [FakeMicrosoft::HOST.FakeMicrosoft::TENANT.'/v2.0', true];
        yield 'personal accounts only' => [FakeMicrosoft::HOST.MicrosoftSettings::CONSUMER_TENANT.'/v2.0', false];
        yield 'not said' => [null, false];
    }

    public function testAKeyOfOneTenantDoesNotSignForAnotherByNamingASharedKey(): void
    {
        $this->microsoft->moreKeys = [FakeMicrosoft::publicKey('one-tenant', FakeMicrosoft::HOST.self::OTHER_TENANT.'/v2.0', otherKey: true)];
        $state = $this->answer($this->provider(), otherKey: true);

        $this->refused(['state' => $state, 'code' => 'c'], 'The key that signed the ID token is not one of its issuer.');
    }

    public function testATokenThatDoesNotNameItsKeyIsRefused(): void
    {
        $provider = $this->provider();
        $state = $this->answer($provider, header: ['kid' => null]);

        $this->refused(['state' => $state, 'code' => 'c'], 'The key that signed the ID token is not one of its issuer.');
    }

    public function testAnotherSignatureIsRefused(): void
    {
        $state = $this->answer($this->provider(), otherKey: true);

        $this->refused(['state' => $state, 'code' => 'c'], 'The ID token signature is invalid.');
    }

    public function testAnAnswerWithoutAnIdTokenIsRefused(): void
    {
        $state = $this->provider()->start($this->request(), self::CALLBACK)->state;
        $this->refused(['state' => $state, 'code' => 'c'], 'The token endpoint answered without an ID token.');

        $this->microsoft->idToken = '';
        $state = $this->provider()->start($this->request(), self::CALLBACK)->state;
        $this->refused(['state' => $state, 'code' => 'c'], 'The token endpoint answered without an ID token.');
    }

    /**
     * @param array<string, mixed> $query
     */
    #[DataProvider('badReturns')]
    public function testAReturnThatDoesNotHoldIsRefusedBeforeTheCodeIsSent(array $query, string $cause, int $later = 0): void
    {
        $state = $this->provider()->start($this->request(), self::CALLBACK)->state;
        $this->clock->sleep($later);
        $this->refused(array_map(static fn (mixed $value): mixed => '%state%' === $value ? $state : $value, $query), $cause);
        self::assertCount(1, $this->microsoft->requests);
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: string, 2?: int}>
     */
    public static function badReturns(): iterable
    {
        yield 'no state' => [['code' => 'c'], 'no sign-in waits for this state'];
        yield 'an empty state' => [['state' => '', 'code' => 'c'], 'no sign-in waits for this state'];
        yield 'a list for a state' => [['state' => ['%state%'], 'code' => 'c'], 'no sign-in waits for this state'];
        yield 'an error' => [['state' => '%state%', 'error' => 'access_denied', 'code' => 'c'], 'Microsoft answered with an error'];
        yield 'no code' => [['state' => '%state%'], 'the answer has no code'];
        yield 'an empty code' => [['state' => '%state%', 'code' => ''], 'the answer has no code'];
        yield 'too late' => [['state' => '%state%', 'code' => 'c'], 'the sign-in waited too long', 601];
    }

    public function testAnAnswerAtTheLastSecondHolds(): void
    {
        $state = $this->answer($this->provider());
        $this->clock->sleep(600);

        self::assertSame('ada@example.com', $this->provider()->finish($this->request(['state' => $state, 'code' => 'c']), self::CALLBACK)->email);
    }

    public function testARefusedReturnNeedsNoLogger(): void
    {
        $this->expectExceptionObject(Refused::because('external.failed'));
        $this->provider(logging: false)->finish($this->request(), self::CALLBACK);
    }

    /**
     * @param array<string, mixed> $claims
     * @param array<string, mixed> $header
     */
    private function answer(MicrosoftProvider $provider, array $claims = [], array $header = [], bool $otherKey = false): string
    {
        $state = $provider->start($this->request(), self::CALLBACK)->state;
        $held = $this->session->get(SignInAttempts::PREFIX.$state);
        self::assertIsArray($held);
        self::assertIsString($held['nonce']);
        $this->microsoft->idToken = FakeMicrosoft::sign(FakeMicrosoft::claims($held['nonce'], $claims), $header, $otherKey);

        return $state;
    }

    private function announce(string $endpoint): void
    {
        $this->microsoft->answers[FakeMicrosoft::DISCOVERY] = new MockResponse((string) json_encode([
            'issuer' => FakeMicrosoft::HOST.'{tenantid}/v2.0',
            'authorization_endpoint' => $endpoint,
            'token_endpoint' => FakeMicrosoft::TOKEN,
            'jwks_uri' => FakeMicrosoft::JWKS,
        ]), ['response_headers' => ['content-type: application/json']]);
    }

    /**
     * @param array<array-key, mixed> $query
     */
    private function refused(array $query, string $cause, ?MicrosoftSettings $settings = null): void
    {
        try {
            $this->provider($settings)->finish($this->request($query), self::CALLBACK);
            self::fail('The return was accepted.');
        } catch (Refused $refused) {
            self::assertSame(['external.failed'], $refused->reasons);
        }

        self::assertStringContainsString($cause, (string) json_encode($this->logger->records));
    }

    private function provider(?MicrosoftSettings $settings = null, bool $logging = true): MicrosoftProvider
    {
        $settings ??= new MicrosoftSettings(FakeMicrosoft::CLIENT_ID);
        $transport = $this->microsoft->transport();
        $discovery = MicrosoftServices::discovery($transport, new ArrayAdapter(), $settings);
        $keys = new MicrosoftSigningKeys(new ArrayAdapter());

        return new MicrosoftProvider(new MicrosoftSignIn(
            $discovery,
            new OidcClient($transport, $discovery, FakeMicrosoft::CLIENT_ID, new ClientSecretBasic(FakeMicrosoft::CLIENT_SECRET)),
            new OidcSignatureVerifier($discovery, $keys, $transport, ['RS256'], 3600, true, $this->clock),
            $keys,
            new OidcIdToken($this->clock, $settings->clockSkew),
            $settings,
            new MicrosoftClaims($settings),
            new SignInAttempts(),
            $this->clock,
            $logging ? $this->logger : null,
        ));
    }

    /**
     * @param array<array-key, mixed> $query
     */
    private function request(array $query = []): Request
    {
        $request = new Request($query);
        $request->setSession($this->session);

        return $request;
    }
}
