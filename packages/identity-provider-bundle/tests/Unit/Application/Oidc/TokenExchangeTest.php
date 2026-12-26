<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Unit\Application\Oidc;

use Phil\IdentityProviderBundle\Application\Event\IdentityEventType;
use Phil\IdentityProviderBundle\Application\Exception\OAuthError;
use Phil\IdentityProviderBundle\Application\Jose\Jws;
use Phil\IdentityProviderBundle\Application\Oidc\Authorization;
use Phil\IdentityProviderBundle\Application\Oidc\ClientRegistry;
use Phil\IdentityProviderBundle\Application\Oidc\ProviderSettings;
use Phil\IdentityProviderBundle\Application\Oidc\SigningKeys;
use Phil\IdentityProviderBundle\Application\Oidc\Tokens;
use Phil\IdentityProviderBundle\Domain\Jose\SigningAlgorithm;
use Phil\IdentityProviderBundle\Domain\Model\Account\Account;
use Phil\IdentityProviderBundle\Domain\Model\Oidc\Client;
use Phil\IdentityProviderBundle\Domain\Oidc\Pkce;
use Phil\IdentityProviderBundle\Infrastructure\Http\Oidc\MetadataController;
use Phil\IdentityProviderBundle\Infrastructure\Http\Oidc\TokenController;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryClientRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryGrantRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemorySigningKeyRepository;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\DatedDelegations;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\InterleavedGrants;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\Query;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\RecordingCipher;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\Services;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * The token-exchange grant (RFC 8693): an access token the client holds swapped for another, never wider, never
 * longer-lived, ended with it; an actor token naming who acts.
 */
#[CoversClass(Tokens::class)]
#[CoversClass(TokenController::class)]
#[CoversClass(MetadataController::class)]
#[CoversClass(ProviderSettings::class)]
final class TokenExchangeTest extends TestCase
{
    private const string ISSUER = 'https://id.example';

    private const string VERIFIER = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';

    private const string REDIRECT = 'https://app.example/cb';

    private const string API = 'https://api.example';

    private const string DOWNSTREAM = 'https://downstream.example';

    private Services $services;

    private InMemoryClientRepository $clients;

    private InMemoryGrantRepository $grants;

    private InMemorySigningKeyRepository $keyStore;

    private ProviderSettings $settings;

    private DatedDelegations $delegations;

    private Account $parent;

    private Account $child;

    private Client $app;

    private Client $api;

    private string $apiSecret;

    protected function setUp(): void
    {
        $this->services = new Services();
        $this->clients = new InMemoryClientRepository();
        $this->grants = new InMemoryGrantRepository();
        $this->keyStore = new InMemorySigningKeyRepository();
        $this->settings = new ProviderSettings(self::ISSUER, SigningAlgorithm::ES256, tokenExchange: true);
        $this->delegations = new DatedDelegations();
        $this->parent = $this->services->account('parent@example.com');
        $this->child = $this->services->account('child@example.com');
        $registry = new ClientRegistry($this->clients, $this->services->clock, $this->settings);
        [$this->app] = $registry->register('app', 'App', [self::REDIRECT], [], ['email', 'offline_access'], resources: [self::API]);
        [$this->api, $secret] = $registry->register('api', 'API', ['https://api.example/cb'], [], [], resources: [self::API, self::DOWNSTREAM]);
        $this->apiSecret = (string) $secret;
    }

    public function testTheGrantIsOffUntilTheProviderAllowsIt(): void
    {
        $token = $this->accessToken($this->child);
        $this->settings = new ProviderSettings(self::ISSUER, SigningAlgorithm::ES256);

        $this->assertOAuthError('unsupported_grant_type', fn (): array => $this->exchange($this->app, $token));
        self::assertNotContains(Tokens::TOKEN_EXCHANGE, $this->grantTypes());
        $this->settings = new ProviderSettings(self::ISSUER, SigningAlgorithm::ES256, tokenExchange: true);
        self::assertContains(Tokens::TOKEN_EXCHANGE, $this->grantTypes());
    }

    public function testAClientExchangesItsOwnTokenForANarrowerOneThatLivesNoLonger(): void
    {
        $subject = $this->accessToken($this->child, 'openid email offline_access');
        $subjectClaims = $this->decode($subject);
        $this->services->clock->sleep(100);

        $response = $this->exchange($this->app, $subject, scope: 'email');

        self::assertSame(['access_token', 'issued_token_type', 'token_type', 'expires_in', 'scope'], array_keys($response));
        self::assertSame([Tokens::ACCESS_TOKEN_TYPE, 'Bearer', 500, 'email'], [$response['issued_token_type'], $response['token_type'], $response['expires_in'], $response['scope']]);
        $claims = $this->decode((string) $response['access_token']);
        self::assertSame([$subjectClaims['sub'], self::ISSUER, 'app', 'email', $subjectClaims['exp'], $subjectClaims['auth_time']], [$claims['sub'], $claims['aud'], $claims['client_id'], $claims['scope'], $claims['exp'], $claims['auth_time']]);
        self::assertArrayNotHasKey('act', $claims);
        self::assertSame($this->family($subject), $this->family((string) $response['access_token']));
        self::assertSame([IdentityEventType::TokensIssued->value, $this->child->id(), ['client' => 'app', 'family' => $this->family($subject), 'grant' => 'token_exchange']], array_last($this->services->audit->records));

        $whole = $this->exchange($this->app, $subject);
        self::assertSame('openid email', $whole['scope'], 'a refresh token is never issued, so offline_access goes');
        $this->assertOAuthError('invalid_scope', fn (): array => $this->exchange($this->app, $subject, scope: 'openid phone'));
    }

    public function testAResourceServerExchangesATokenMeantForItForAnotherOfItsResources(): void
    {
        $subject = $this->accessToken($this->child, 'openid', self::API);

        $response = $this->exchange($this->api, $subject, resource: self::DOWNSTREAM);

        $claims = $this->decode((string) $response['access_token']);
        self::assertSame([self::DOWNSTREAM.'/', 'api'], [$claims['aud'], $claims['client_id']]);
        $this->assertOAuthError('invalid_target', fn (): array => $this->exchange($this->api, $subject, resource: 'https://elsewhere.example'));

        [$other] = new ClientRegistry($this->clients, $this->services->clock, $this->settings)->register('other', 'Other', ['https://other.example/cb'], [], [], resources: [self::DOWNSTREAM]);
        $this->assertOAuthError('invalid_grant', fn (): array => $this->exchange($other, $subject), 'The subject token is about no account, or was neither issued to the client nor meant for one of its resources.');
        $this->assertOAuthError('invalid_grant', fn (): array => $this->exchange($other, $this->accessToken($this->child)));
    }

    public function testOnlyAConfidentialClientExchangesAndOnlyAccessTokens(): void
    {
        [$public] = new ClientRegistry($this->clients, $this->services->clock, $this->settings)->register('spa', 'SPA', [self::REDIRECT], [], [], public: true);
        $token = $this->accessToken($this->child);

        $this->assertOAuthError('unauthorized_client', fn (): array => $this->exchange($public, $token));
        $this->assertOAuthError('invalid_request', fn (): array => $this->tokens()->exchangeToken($this->app, $token, 'urn:ietf:params:oauth:token-type:id_token', null, null, null, null, null));
        $this->assertOAuthError('invalid_request', fn (): array => $this->tokens()->exchangeToken($this->app, $token, Tokens::ACCESS_TOKEN_TYPE, null, null, 'urn:ietf:params:oauth:token-type:refresh_token', null, null));
        $this->assertOAuthError('invalid_request', fn (): array => $this->tokens()->exchangeToken($this->app, $token, Tokens::ACCESS_TOKEN_TYPE, $token, null, null, null, null));
        $this->assertOAuthError('invalid_request', fn (): array => $this->tokens()->exchangeToken($this->app, $token, Tokens::ACCESS_TOKEN_TYPE, null, Tokens::ACCESS_TOKEN_TYPE, null, null, null));
        $this->assertOAuthError('invalid_request', fn (): array => $this->tokens()->exchangeToken($this->app, $token, Tokens::ACCESS_TOKEN_TYPE, $token, 'urn:ietf:params:oauth:token-type:jwt', null, null, null));
        $this->assertOAuthError('invalid_request', fn (): array => $this->exchange($this->app, 'not-a-token'), 'The subject token is not a valid access token of the provider.');
        self::assertSame(Tokens::ACCESS_TOKEN_TYPE, $this->tokens()->exchangeToken($this->app, $token, Tokens::ACCESS_TOKEN_TYPE, null, null, Tokens::ACCESS_TOKEN_TYPE, null, null)['issued_token_type']);
    }

    public function testAnActorTokenNamesWhoActsWhileTheDelegationHolds(): void
    {
        $subject = $this->accessToken($this->child);
        $actor = $this->accessToken($this->parent);
        $this->assertOAuthError('invalid_grant', fn (): array => $this->exchange($this->app, $subject, $actor), 'The delegation no longer holds.');

        $this->delegations->allow($this->parent->id(), $this->child->id(), $this->services->clock->now()->modify('+1 day'));
        $response = $this->exchange($this->app, $subject, $actor);

        $claims = $this->decode((string) $response['access_token']);
        self::assertSame($this->child->id(), $claims['sub']);
        self::assertSame(['sub' => $this->parent->id()], $claims['act']);
        self::assertSame(['sub' => $this->parent->id()], $this->tokens()->introspect($this->app, (string) $response['access_token'])['act'] ?? null);
        self::assertSame($this->parent->id(), array_last($this->services->audit->records)[2]['actor'] ?? null);

        $this->assertOAuthError('invalid_request', fn (): array => $this->exchange($this->app, (string) $response['access_token'], $actor), 'A subject token that already names actors takes no actor token.');
        $this->assertOAuthError('invalid_request', fn (): array => $this->exchange($this->app, $subject, 'not-a-token'), 'The actor token is not a valid access token of the provider.');
    }

    public function testWhateverEndsTheSubjectTokenEndsTheExchangedOne(): void
    {
        $subject = $this->accessToken($this->child);
        $exchanged = (string) $this->exchange($this->app, $subject)['access_token'];

        $this->grants->revokeFamily($this->family($subject), $this->services->clock->now(), $this->services->clock->now()->modify('+1 hour'));

        self::assertSame(['active' => false], $this->tokens()->introspect($this->app, $exchanged));
        $this->assertOAuthError('invalid_request', fn (): array => $this->exchange($this->app, $subject));
    }

    public function testADisabledAccountOrClientIsNotExchanged(): void
    {
        $subject = $this->accessToken($this->child);
        $this->child->disable($this->services->clock->now());
        $this->services->accounts->save($this->child);
        $this->assertOAuthError('invalid_grant', fn (): array => $this->exchange($this->app, $subject), 'The account is disabled.');

        $other = $this->accessToken($this->parent, 'openid', self::API);
        $this->exchange($this->api, $other);
        $this->app->disable($this->services->clock->now());
        $this->clients->save($this->app);
        $this->assertOAuthError('invalid_grant', fn (): array => $this->exchange($this->api, $other));
        $this->clients->remove($this->app);
        $this->assertOAuthError('invalid_grant', fn (): array => $this->exchange($this->api, $other));
    }

    public function testATokenAboutNoAccountIsNotExchanged(): void
    {
        $token = (string) $this->tokens()->clientCredentials($this->app, null, self::API)['access_token'];

        $this->assertOAuthError('invalid_grant', fn (): array => $this->exchange($this->api, $token), 'The subject token is about no account, or was neither issued to the client nor meant for one of its resources.');
    }

    public function testAnExchangeLeftWithoutScopeAnswersWithoutOne(): void
    {
        $response = $this->exchange($this->app, $this->accessToken($this->child, 'openid offline_access'), scope: '');

        self::assertArrayNotHasKey('scope', $response);
    }

    public function testTheEndpointReadsTheParametersOfTheGrant(): void
    {
        $subject = $this->accessToken($this->child, 'openid', self::API);
        $secret = $this->apiSecret;
        $controller = new TokenController($this->tokens());
        $post = static fn (array $body): Request => Request::create('/token', 'POST', $body, server: ['PHP_AUTH_USER' => 'api', 'PHP_AUTH_PW' => $secret]);
        $grant = ['grant_type' => Tokens::TOKEN_EXCHANGE, 'subject_token' => $subject, 'subject_token_type' => Tokens::ACCESS_TOKEN_TYPE];

        $response = $this->answer($controller->token($post($grant + ['audience' => self::DOWNSTREAM])));
        self::assertIsString($response['access_token'] ?? null);
        self::assertSame(self::DOWNSTREAM.'/', $this->decode($response['access_token'])['aud']);

        $refused = $this->answer($controller->token($post($grant + ['audience' => self::DOWNSTREAM, 'resource' => self::DOWNSTREAM])));
        self::assertSame('invalid_target', $refused['error'] ?? null);

        $missing = $this->answer($controller->token($post(['grant_type' => Tokens::TOKEN_EXCHANGE, 'subject_token' => $subject])));
        self::assertSame('invalid_request', $missing['error'] ?? null);

        $ignored = $this->answer($controller->token($post(['grant_type' => 'client_credentials', 'audience' => 'https://elsewhere.example'])));
        self::assertSame('invalid_target', $ignored['error'] ?? null, 'without a resource, a client with two names its own');
    }

    public function testRevokingATokenRevokesThoseExchangedFromIt(): void
    {
        $subject = $this->accessToken($this->child, 'openid', self::API);
        $second = (string) $this->exchange($this->api, $subject, resource: self::API)['access_token'];
        $third = (string) $this->exchange($this->api, $second, resource: self::DOWNSTREAM)['access_token'];
        self::assertTrue($this->tokens()->introspect($this->api, $third)['active']);

        $this->tokens()->revoke($this->app, $subject);

        self::assertFalse($this->tokens()->introspect($this->api, $second)['active']);
        self::assertFalse($this->tokens()->introspect($this->api, $third)['active']);
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function revocations(): iterable
    {
        yield 'the token alone' => [false];
        yield 'its family' => [true];
    }

    #[DataProvider('revocations')]
    public function testATokenRevokedWhileItIsExchangedGivesNone(bool $family): void
    {
        $subject = $this->accessToken($this->child);
        $grants = new InterleavedGrants($this->grants);
        $grants->meanwhile = function () use ($subject, $family): void {
            $id = $this->decode($subject)['jti'];
            self::assertIsString($id);
            $now = $this->services->clock->now();

            if ($family) {
                // The mark alone, as a revocation leaves it that has not reached the tokens yet.
                $this->grants->revokeFamily('OTHER', $now, $now);
                $this->grants->revokeFamily($this->family($subject), $now, $now->modify('+1 day'));
            } else {
                $token = $this->grants->token($id);
                self::assertNotNull($token);
                $token->revoke($now);
                $this->grants->saveToken($token);
            }
        };
        $tokens = new Tokens($this->clients, $grants, $this->services->accounts, $this->keys(), $this->settings, $this->services->clock, $this->services->journal);

        $this->assertOAuthError('invalid_grant', fn (): array => $tokens->exchangeToken($this->app, $subject, Tokens::ACCESS_TOKEN_TYPE, null, null, null, null, null));
        self::assertSame([], $this->grants->activeFor($this->child->id()));
    }

    public function testWithdrawingAConsentRevokesWhatAnotherClientExchanged(): void
    {
        $subject = $this->accessToken($this->child, 'openid', self::API);
        $exchanged = (string) $this->exchange($this->api, $subject, resource: self::API)['access_token'];
        $further = (string) $this->exchange($this->api, $exchanged, resource: self::DOWNSTREAM)['access_token'];
        $authorization = new Authorization($this->clients, $this->grants, $this->settings, $this->services->clock, $this->services->journal);

        $authorization->withdrawConsent($this->child, 'api');
        self::assertFalse($this->tokens()->introspect($this->api, $exchanged)['active']);
        self::assertFalse($this->tokens()->introspect($this->api, $further)['active']);
        self::assertTrue($this->tokens()->introspect($this->app, $subject)['active'], "the family is the other client's");

        $exchanged = (string) $this->exchange($this->api, $subject, resource: self::API)['access_token'];
        $authorization->withdrawConsent($this->child, 'app');
        self::assertFalse($this->tokens()->introspect($this->api, $exchanged)['active']);
        self::assertTrue($this->grants->isFamilyRevoked($this->family($subject)));
    }

    /**
     * @return array<string, int|string>
     */
    private function exchange(Client $client, string $subject, ?string $actor = null, ?string $scope = null, ?string $resource = null): array
    {
        return $this->tokens()->exchangeToken($client, $subject, Tokens::ACCESS_TOKEN_TYPE, $actor, null === $actor ? null : Tokens::ACCESS_TOKEN_TYPE, null, $scope, $resource);
    }

    private function accessToken(Account $account, string $scope = 'openid', ?string $resource = null): string
    {
        $authorization = new Authorization($this->clients, $this->grants, $this->settings, $this->services->clock, $this->services->journal, $this->delegations);
        $request = $authorization->parse(['response_type' => 'code', 'client_id' => 'app', 'redirect_uri' => self::REDIRECT, 'scope' => $scope, 'state' => 'xyz', 'code_challenge' => Pkce::challengeOf(self::VERIFIER), 'code_challenge_method' => 'S256']);
        $authorization->grantConsent($account, $request);
        $code = Query::get($authorization->issueCode($request, $account, $this->services->clock->now(), ['pwd'], null), 'code');

        return (string) $this->tokens()->exchangeCode($this->app, $code, self::REDIRECT, self::VERIFIER, $resource)['access_token'];
    }

    /**
     * @return array<array-key, mixed>
     */
    private function answer(JsonResponse $response): array
    {
        $answer = json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($answer);

        return $answer;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function grantTypes(): array
    {
        $types = $this->discovery()['grant_types_supported'] ?? null;
        self::assertIsArray($types);

        return $types;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function discovery(): array
    {
        $routes = new RouteCollection();

        foreach (['phil_identity_provider_oidc_authorize', 'phil_identity_provider_oidc_token', 'phil_identity_provider_oidc_userinfo', 'phil_identity_provider_oidc_jwks', 'phil_identity_provider_oidc_end_session', 'phil_identity_provider_oidc_revoke', 'phil_identity_provider_oidc_introspect'] as $name) {
            $routes->add($name, new Route('/'.$name));
        }

        $document = json_decode((string) new MetadataController($this->settings, $this->keys(), new UrlGenerator($routes, new RequestContext()))->discovery()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($document);

        return $document;
    }

    private function tokens(): Tokens
    {
        return new Tokens($this->clients, $this->grants, $this->services->accounts, $this->keys(), $this->settings, $this->services->clock, $this->services->journal, null, null, $this->delegations);
    }

    private function keys(): SigningKeys
    {
        return new SigningKeys($this->keyStore, new RecordingCipher(), $this->settings, $this->services->clock, new LockFactory(new InMemoryStore()), $this->services->journal);
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(string $token): array
    {
        return Jws::decode($token, $this->keys()->publicKey(...));
    }

    private function family(string $accessToken): string
    {
        $jti = $this->decode($accessToken)['jti'];
        self::assertIsString($jti);

        return (string) $this->grants->token($jti)?->family();
    }

    private function assertOAuthError(string $error, callable $operation, ?string $description = null): void
    {
        try {
            $operation();
            self::fail('Accepted, expected '.$error);
        } catch (OAuthError $oAuthError) {
            self::assertSame($error, $oAuthError->error);
            self::assertSame($description ?? $oAuthError->description, $oAuthError->description);
        }
    }
}
