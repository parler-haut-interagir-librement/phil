<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Unit\Application\Oidc;

use DateTimeImmutable;
use Phil\Ddd\Exception\InvalidValue;
use Phil\IdentityProviderBundle\Application\Event\IdentityEventType;
use Phil\IdentityProviderBundle\Application\Exception\OAuthError;
use Phil\IdentityProviderBundle\Application\Jose\Jws;
use Phil\IdentityProviderBundle\Application\Oidc\Actors;
use Phil\IdentityProviderBundle\Application\Oidc\Authorization;
use Phil\IdentityProviderBundle\Application\Oidc\ClientRegistry;
use Phil\IdentityProviderBundle\Application\Oidc\ProviderSettings;
use Phil\IdentityProviderBundle\Application\Oidc\SigningKeys;
use Phil\IdentityProviderBundle\Application\Oidc\Tokens;
use Phil\IdentityProviderBundle\Domain\Jose\SigningAlgorithm;
use Phil\IdentityProviderBundle\Domain\Model\Account\Account;
use Phil\IdentityProviderBundle\Domain\Model\Oidc\AuthorizationCode;
use Phil\IdentityProviderBundle\Domain\Model\Oidc\Client;
use Phil\IdentityProviderBundle\Domain\Model\Oidc\Consent;
use Phil\IdentityProviderBundle\Domain\Model\Oidc\IssuedToken;
use Phil\IdentityProviderBundle\Domain\Oidc\Pkce;
use Phil\IdentityProviderBundle\Domain\Oidc\SubjectType;
use Phil\IdentityProviderBundle\Domain\Oidc\TokenKind;
use Phil\IdentityProviderBundle\Infrastructure\Http\Oidc\UserinfoController;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryClientRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryGrantRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemorySigningKeyRepository;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\DatedDelegations;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\Query;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\RecordingCipher;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\Services;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

/**
 * The `act` claim (RFC 8693, section 4.1): who acts for whom in the tokens, the chain checked again at each use and
 * refused past its limit.
 */
#[CoversClass(Actors::class)]
#[CoversClass(Authorization::class)]
#[CoversClass(Tokens::class)]
#[CoversClass(ProviderSettings::class)]
#[CoversClass(AuthorizationCode::class)]
#[CoversClass(IssuedToken::class)]
#[CoversClass(UserinfoController::class)]
final class ActorClaimTest extends TestCase
{
    private const string ISSUER = 'https://id.example';

    private const string VERIFIER = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';

    private const string REDIRECT = 'https://app.example/cb';

    private Services $services;

    private InMemoryClientRepository $clients;

    private InMemoryGrantRepository $grants;

    private InMemorySigningKeyRepository $keyStore;

    private ProviderSettings $settings;

    private DatedDelegations $delegations;

    private Account $parent;

    private Account $child;

    private Client $client;

    protected function setUp(): void
    {
        $this->services = new Services();
        $this->clients = new InMemoryClientRepository();
        $this->grants = new InMemoryGrantRepository();
        $this->keyStore = new InMemorySigningKeyRepository();
        $this->settings = new ProviderSettings(self::ISSUER, SigningAlgorithm::ES256);
        $this->delegations = new DatedDelegations();
        $this->parent = $this->services->account('parent@example.com');
        $this->child = $this->services->account('child@example.com');
        [$this->client] = new ClientRegistry($this->clients, $this->services->clock, $this->settings)->register('app', 'App', [self::REDIRECT], [], ['offline_access']);
    }

    public function testTheTokensOfAParentActingForAChildAreAboutTheChildAndNameTheParent(): void
    {
        $this->actAsChild();
        $response = $this->tokens()->exchangeCode($this->client, $this->code($this->parent), self::REDIRECT, self::VERIFIER);

        $access = $this->decode((string) $response['access_token']);
        $id = $this->decode((string) $response['id_token']);
        self::assertSame($this->child->id(), $access['sub']);
        self::assertSame(['sub' => $this->parent->id()], $access['act']);
        self::assertSame($this->child->id(), $id['sub']);
        self::assertSame(['sub' => $this->parent->id()], $id['act']);

        $introspection = $this->tokens()->introspect($this->client, (string) $response['access_token']);
        self::assertTrue($introspection['active']);
        self::assertSame(['sub' => $this->parent->id()], $introspection['act']);
        self::assertSame($this->child->id(), $introspection['sub']);

        [$account, , , $act] = $this->tokens()->bearer((string) $response['access_token']);
        self::assertSame($this->child->id(), $account->id());
        self::assertSame(['sub' => $this->parent->id()], $act, 'userinfo names the actor too');
        $userinfo = new UserinfoController($this->tokens())->userinfo(Request::create('/userinfo', 'GET', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$response['access_token']]));
        self::assertSame(['sub' => $this->child->id(), 'act' => ['sub' => $this->parent->id()]], json_decode((string) $userinfo->getContent(), true, flags: \JSON_THROW_ON_ERROR));
        self::assertSame([IdentityEventType::TokensIssued->value, $this->child->id(), ['client' => 'app', 'family' => $this->family((string) $response['access_token']), 'actor' => $this->parent->id()]], array_last($this->services->audit->records));
    }

    public function testTheAccountActedForMustHaveConsentedToTheClientItself(): void
    {
        $this->actAsChild(childConsented: false);
        $authorization = new Authorization($this->clients, $this->grants, $this->settings, $this->services->clock, $this->services->journal, $this->delegations);
        $request = $authorization->parse(['response_type' => 'code', 'client_id' => 'app', 'redirect_uri' => self::REDIRECT, 'scope' => 'openid', 'state' => 'xyz', 'code_challenge' => Pkce::challengeOf(self::VERIFIER), 'code_challenge_method' => 'S256']);
        $authorization->grantConsent($this->parent, $request);

        self::assertFalse($authorization->needsConsent($this->parent, $request), 'the person who acts consented on the page');
        self::assertSame('consent_required', Query::get($this->authorize($this->parent), 'error'));

        $this->clients->saveConsent(Consent::grant($this->child->id(), 'app', ['email'], $this->services->clock->now()));
        self::assertSame('consent_required', Query::get($this->authorize($this->parent), 'error'), 'a consent that leaves a scope out is not enough');

        $this->clients->saveConsent(Consent::grant($this->child->id(), 'app', ['openid'], $this->services->clock->now()));
        self::assertNotSame('', Query::get($this->authorize($this->parent), 'code'));
    }

    public function testAFirstPartyClientNeedsNoConsentOfTheAccountActedFor(): void
    {
        $this->actAsChild(childConsented: false);
        new ClientRegistry($this->clients, $this->services->clock, $this->settings)->register('first', 'First', [self::REDIRECT], [], [], firstParty: true);
        $authorization = new Authorization($this->clients, $this->grants, $this->settings, $this->services->clock, $this->services->journal, $this->delegations);
        $request = $authorization->parse(['response_type' => 'code', 'client_id' => 'first', 'redirect_uri' => self::REDIRECT, 'scope' => 'openid', 'state' => 'xyz', 'code_challenge' => Pkce::challengeOf(self::VERIFIER), 'code_challenge_method' => 'S256']);

        self::assertNotSame('', Query::get($authorization->issueCode($request, $this->parent, $this->services->clock->now(), ['pwd'], null), 'code'));
    }

    public function testAConsentWithdrawnByThePersonWhoActsEndsWhatNamesThem(): void
    {
        $this->actAsChild();
        $code = $this->code($this->parent);
        $response = $this->tokens()->exchangeCode($this->client, $this->code($this->parent), self::REDIRECT, self::VERIFIER);
        $authorization = new Authorization($this->clients, $this->grants, $this->settings, $this->services->clock, $this->services->journal, $this->delegations);

        $consent = $this->clients->consent($this->parent->id(), 'app');
        self::assertNotNull($consent);
        $this->clients->removeConsent($consent);
        $this->assertOAuthError('invalid_grant', fn (): array => $this->tokens()->exchangeCode($this->client, $code, self::REDIRECT, self::VERIFIER));
        self::assertTrue($this->tokens()->introspect($this->client, (string) $response['access_token'])['active']);

        $authorization->withdrawConsent($this->parent, 'app');
        self::assertFalse($this->tokens()->introspect($this->client, (string) $response['access_token'])['active']);
    }

    public function testATokenOfAPersonActingForThemselfHasNoActClaim(): void
    {
        $response = $this->tokens()->exchangeCode($this->client, $this->code($this->parent), self::REDIRECT, self::VERIFIER);

        self::assertArrayNotHasKey('act', $this->decode((string) $response['access_token']));
        self::assertArrayNotHasKey('act', $this->decode((string) $response['id_token']));
        self::assertArrayNotHasKey('act', $this->tokens()->introspect($this->client, (string) $response['access_token']));
        self::assertNull($this->tokens()->bearer((string) $response['access_token'])[3]);
        self::assertSame([], $this->grants->token($this->jti((string) $response['access_token']))?->actors());
    }

    public function testTheActorIsNamedByItsSubjectForTheClient(): void
    {
        $this->settings = new ProviderSettings(self::ISSUER, SigningAlgorithm::ES256, subjectType: SubjectType::Opaque, subjectSalt: str_repeat('s', 32));
        $this->actAsChild();
        $response = $this->tokens()->exchangeCode($this->client, $this->code($this->parent), self::REDIRECT, self::VERIFIER);

        $act = $this->decode((string) $response['access_token'])['act'];
        self::assertSame(['sub' => $this->tokens()->subject($this->parent->id(), 'app')], $act);
        self::assertNotSame(['sub' => $this->parent->id()], $act);
    }

    public function testAChainWithinTheLimitNestsThePriorActor(): void
    {
        $grandparent = $this->services->account('grandparent@example.com');
        $this->settings = new ProviderSettings(self::ISSUER, SigningAlgorithm::ES256, actorChainLimit: 2);
        $this->delegations->acting[$grandparent->id()] = [$this->parent->id(), $this->child->id()];
        $this->delegations->allow($this->parent->id(), $this->child->id(), $this->later())->allow($grandparent->id(), $this->parent->id(), $this->later());
        $this->clients->saveConsent(Consent::grant($this->child->id(), 'app', ['openid'], $this->services->clock->now()));

        $response = $this->tokens()->exchangeCode($this->client, $this->code($grandparent), self::REDIRECT, self::VERIFIER);

        $access = $this->decode((string) $response['access_token']);
        self::assertSame($this->child->id(), $access['sub']);
        self::assertSame(['sub' => $this->parent->id(), 'act' => ['sub' => $grandparent->id()]], $access['act']);
    }

    public function testAChainLongerThanTheLimitIsRefusedAtTheAuthorization(): void
    {
        $grandparent = $this->services->account('grandparent@example.com');
        $this->delegations->acting[$grandparent->id()] = [$this->parent->id(), $this->child->id()];
        $this->delegations->allow($this->parent->id(), $this->child->id(), $this->later())->allow($grandparent->id(), $this->parent->id(), $this->later());

        $redirect = $this->authorize($grandparent);

        self::assertSame('access_denied', Query::get($redirect, 'error'));
        self::assertArrayNotHasKey('code', Query::of($redirect));
    }

    public function testADelegationTheApplicationDoesNotAllowIsRefusedAtTheAuthorization(): void
    {
        $this->delegations->acting[$this->parent->id()] = [$this->child->id()];

        self::assertSame('access_denied', Query::get($this->authorize($this->parent), 'error'));
    }

    public function testAChainThatNamesAnAccountTwiceIsRefused(): void
    {
        $this->settings = new ProviderSettings(self::ISSUER, SigningAlgorithm::ES256, actorChainLimit: 3);
        $this->delegations->acting[$this->parent->id()] = [$this->child->id(), $this->parent->id()];
        $this->delegations->allow($this->parent->id(), $this->child->id(), $this->later())->allow($this->child->id(), $this->parent->id(), $this->later());

        self::assertSame('access_denied', Query::get($this->authorize($this->parent), 'error'));
    }

    public function testACodeWhoseDelegationEndedBeforeItsExchangeIsRefused(): void
    {
        $this->actAsChild($this->services->clock->now()->modify('+30 seconds'));
        $code = $this->code($this->parent);
        $this->services->clock->modify('+30 seconds');

        $this->assertOAuthError('invalid_grant', fn (): array => $this->tokens()->exchangeCode($this->client, $code, self::REDIRECT, self::VERIFIER), 'The delegation of the code no longer holds.');
    }

    public function testACodeThatNamesActorsIsRefusedWithoutTheDelegationsOfTheApplication(): void
    {
        $this->actAsChild();
        $code = $this->code($this->parent);
        $tokens = new Tokens($this->clients, $this->grants, $this->services->accounts, $this->keys(), $this->settings, $this->services->clock, $this->services->journal);

        $this->assertOAuthError('invalid_grant', fn (): array => $tokens->exchangeCode($this->client, $code, self::REDIRECT, self::VERIFIER));
    }

    public function testARefreshKeepsTheActorAndIsRefusedWithItsFamilyOnceTheDelegationEnds(): void
    {
        $this->actAsChild($this->services->clock->now()->modify('+1 hour'));
        $tokens = $this->tokens();
        $first = $tokens->exchangeCode($this->client, $this->code($this->parent, 'openid offline_access'), self::REDIRECT, self::VERIFIER);

        $second = $tokens->refresh($this->client, (string) $first['refresh_token'], null);
        self::assertSame(['sub' => $this->parent->id()], $this->decode((string) $second['access_token'])['act']);
        self::assertSame([$this->parent->id()], $this->grants->token(IssuedToken::idOfRefresh((string) $second['refresh_token']))?->actors());

        $this->services->clock->modify('+1 hour');
        $this->assertOAuthError('invalid_grant', fn (): array => $tokens->refresh($this->client, (string) $second['refresh_token'], null), 'The delegation of the refresh token no longer holds.');
        self::assertTrue($this->grants->isFamilyRevoked($this->family((string) $second['access_token'])));
    }

    public function testAnAccessTokenIsInactiveOnceItsDelegationEnds(): void
    {
        $this->actAsChild($this->services->clock->now()->modify('+60 seconds'));
        $tokens = $this->tokens();
        $response = $tokens->exchangeCode($this->client, $this->code($this->parent), self::REDIRECT, self::VERIFIER);
        $this->services->clock->modify('+60 seconds');

        self::assertSame(['active' => false], $tokens->introspect($this->client, (string) $response['access_token']));
        $this->assertOAuthError('invalid_token', static fn (): array => $tokens->bearer((string) $response['access_token']));
    }

    public function testAnAccessTokenIsInactiveOnceItsActorIsDisabled(): void
    {
        $this->actAsChild();
        $tokens = $this->tokens();
        $response = $tokens->exchangeCode($this->client, $this->code($this->parent), self::REDIRECT, self::VERIFIER);

        $this->parent->disable($this->services->clock->now());
        $this->services->accounts->save($this->parent);

        self::assertSame(['active' => false], $tokens->introspect($this->client, (string) $response['access_token']));
        $this->assertOAuthError('invalid_token', static fn (): array => $tokens->bearer((string) $response['access_token']));
    }

    public function testAnActorThatNoLongerExistsEndsTheToken(): void
    {
        $this->actAsChild();
        $tokens = $this->tokens();
        $response = $tokens->exchangeCode($this->client, $this->code($this->parent), self::REDIRECT, self::VERIFIER);

        $this->services->accounts->remove($this->parent);

        self::assertSame(['active' => false], $tokens->introspect($this->client, (string) $response['access_token']));
    }

    public function testTheChainOfActorsIsKeptOnTheCodeAndTheToken(): void
    {
        $now = new DateTimeImmutable('2026-11-14 10:00:00');
        $code = AuthorizationCode::issue('code', 'app', 'child', self::REDIRECT, ['openid'], null, null, $now, [], null, 'family', $now, ['parent', 'grandparent']);
        $token = IssuedToken::issue('jti', TokenKind::Access, 'family', 'app', 'child', ['openid'], null, $now, [], $now, $now, null, ['parent']);

        self::assertSame(['parent', 'grandparent'], $code->actors());
        self::assertSame(['parent'], $token->actors());
        self::assertSame([], AuthorizationCode::issue('code', 'app', 'child', self::REDIRECT, ['openid'], null, null, $now, [], null, 'family', $now)->actors());
    }

    public function testTheClaimNestsEachPriorActor(): void
    {
        self::assertNull(Actors::claim([]));
        self::assertSame(['sub' => 'a'], Actors::claim(['a']));
        self::assertSame(['sub' => 'a', 'act' => ['sub' => 'b', 'act' => ['sub' => 'c']]], Actors::claim(['a', 'b', 'c']));
    }

    public function testWithoutDelegationsEveryoneActsForThemself(): void
    {
        $actors = new Actors(null, 1);

        self::assertSame(['someone', []], $actors->of('someone', 'session'));
        self::assertTrue($actors->hold('someone', [], $this->services->clock->now()));
        self::assertFalse($actors->hold('someone', ['other'], $this->services->clock->now()));
    }

    public function testTheLimitOfTheChainIsBetweenOneAndFive(): void
    {
        self::assertSame(5, new ProviderSettings(self::ISSUER, actorChainLimit: 5)->actorChainLimit);

        foreach ([0, 6] as $limit) {
            try {
                new ProviderSettings(self::ISSUER, actorChainLimit: $limit);
                self::fail('Accepted '.$limit);
            } catch (InvalidValue $invalidValue) {
                self::assertSame('A token names 1 to 5 actors.', $invalidValue->getMessage());
            }
        }
    }

    public function testTheUserinfoEndpointTakesTheTokenFromTheHeaderOrTheFormNotBoth(): void
    {
        $token = (string) $this->tokens()->exchangeCode($this->client, $this->code($this->child), self::REDIRECT, self::VERIFIER)['access_token'];
        $controller = new UserinfoController($this->tokens());
        $form = ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'];
        $answer = static function (Response $response): array {
            $answer = json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
            self::assertIsArray($answer);

            return $answer;
        };

        $header = $controller->userinfo(Request::create('/userinfo', 'GET', server: ['HTTP_AUTHORIZATION' => 'bearer '.$token.' ']));
        self::assertSame(['sub' => $this->child->id()], $answer($header));
        self::assertSame('*', $header->headers->get('Access-Control-Allow-Origin'));
        self::assertSame(['sub' => $this->child->id()], $answer($controller->userinfo(Request::create('/userinfo', 'POST', ['access_token' => $token], server: $form))));

        self::assertSame('invalid_request', $answer($controller->userinfo(Request::create('/userinfo', 'POST', ['access_token' => $token], server: $form + ['HTTP_AUTHORIZATION' => 'Bearer '.$token])))['error'] ?? null);
        foreach ([
            'a form read only when posted' => new Request(request: ['access_token' => $token], server: $form + ['REQUEST_METHOD' => 'GET']),
            'a body read only as a form' => new Request(request: ['access_token' => $token], server: ['REQUEST_METHOD' => 'POST', 'CONTENT_TYPE' => 'application/json']),
            'an empty token' => Request::create('/userinfo', 'POST', ['access_token' => ''], server: $form),
            'another scheme' => Request::create('/userinfo', 'GET', server: ['HTTP_AUTHORIZATION' => 'Token: '.$token]),
        ] as $case => $request) {
            self::assertSame('invalid_token', $answer($controller->userinfo($request))['error'] ?? null, $case);
        }
    }

    private function actAsChild(?DateTimeImmutable $until = null, bool $childConsented = true): void
    {
        $this->delegations->acting[$this->parent->id()] = [$this->child->id()];
        $this->delegations->allow($this->parent->id(), $this->child->id(), $until ?? $this->later());

        if ($childConsented) {
            $this->clients->saveConsent(Consent::grant($this->child->id(), 'app', ['openid', 'offline_access'], $this->services->clock->now()));
        }
    }

    private function later(): DatePoint
    {
        return $this->services->clock->now()->modify('+1 day');
    }

    private function authorize(Account $account, string $scope = 'openid'): string
    {
        $authorization = new Authorization($this->clients, $this->grants, $this->settings, $this->services->clock, $this->services->journal, $this->delegations);
        $request = $authorization->parse(['response_type' => 'code', 'client_id' => 'app', 'redirect_uri' => self::REDIRECT, 'scope' => $scope, 'state' => 'xyz', 'code_challenge' => Pkce::challengeOf(self::VERIFIER), 'code_challenge_method' => 'S256']);

        $authorization->grantConsent($account, $request);

        return $authorization->issueCode($request, $account, $this->services->clock->now(), ['pwd'], null);
    }

    private function code(Account $account, string $scope = 'openid'): string
    {
        return Query::get($this->authorize($account, $scope), 'code');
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

    private function jti(string $accessToken): string
    {
        $jti = $this->decode($accessToken)['jti'];
        self::assertIsString($jti);

        return $jti;
    }

    private function family(string $accessToken): string
    {
        return (string) $this->grants->token($this->jti($accessToken))?->family();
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
