<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Unit\Application\Oidc;

use Override;
use Phil\IdentityProviderBundle\Application\Contract\SecretCipher;
use Phil\IdentityProviderBundle\Application\Event\IdentityEventType;
use Phil\IdentityProviderBundle\Application\Exception\OAuthError;
use Phil\IdentityProviderBundle\Application\Oidc\Authorization;
use Phil\IdentityProviderBundle\Application\Oidc\ClientRegistry;
use Phil\IdentityProviderBundle\Application\Oidc\ProviderSettings;
use Phil\IdentityProviderBundle\Application\Oidc\SigningKeys;
use Phil\IdentityProviderBundle\Application\Oidc\Tokens;
use Phil\IdentityProviderBundle\Domain\Jose\SigningAlgorithm;
use Phil\IdentityProviderBundle\Domain\Model\Account\Account;
use Phil\IdentityProviderBundle\Domain\Model\Oidc\Client;
use Phil\IdentityProviderBundle\Domain\Model\Oidc\IssuedToken;
use Phil\IdentityProviderBundle\Domain\Oidc\Pkce;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryAccountSessionRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryClientRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryGrantRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemorySigningKeyRepository;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\Query;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\Services;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use SensitiveParameter;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

/**
 * The order of a refresh, kept on purpose: the presented refresh token is rotated first, then the new tokens are
 * issued. When the issuance fails in between, the old token is already spent and the client signs in again; nothing is
 * granted to anyone (open risk of the threat model).
 */
#[CoversClass(Tokens::class)]
final class RefreshIssuanceFailureTest extends TestCase
{
    private const string ISSUER = 'https://id.example';

    private const string VERIFIER = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';

    private const string CALLBACK = 'https://app.example/cb';

    private Services $services;

    private InMemoryClientRepository $clients;

    private InMemoryGrantRepository $grants;

    private InMemorySigningKeyRepository $keyStore;

    private ProviderSettings $settings;

    protected function setUp(): void
    {
        $this->services = new Services();
        $this->clients = new InMemoryClientRepository();
        $this->grants = new InMemoryGrantRepository();
        $this->keyStore = new InMemorySigningKeyRepository();
        $this->settings = new ProviderSettings(self::ISSUER, SigningAlgorithm::ES256);
    }

    public function testASigningFailureAfterTheRotationSpendsTheOldTokenAndGrantsNothing(): void
    {
        $account = $this->services->account();
        $client = $this->client();
        $response = $this->tokens($this->keyService())->exchangeCode($client, $this->code($account), self::CALLBACK, self::VERIFIER);
        $refresh = (string) $response['refresh_token'];
        $before = \count($this->grants->family($this->stored($refresh)->family()));

        try {
            $this->tokens($this->keyService(down: true))->refresh($client, $refresh, null);
            self::fail('The refresh succeeded with its signing key out of reach.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('The key management service is unreachable.', $runtimeException->getMessage());
        }

        $stored = $this->stored($refresh);
        self::assertTrue($stored->isRotated(), 'The old refresh token is spent before the issuance.');
        self::assertCount($before, $this->grants->family($stored->family()), 'No token is issued.');
        self::assertCount(1, array_keys($this->services->audit->actions(), IdentityEventType::TokensIssued->value, true), 'Only the exchange issued tokens.');

        $back = $this->tokens($this->keyService());

        try {
            $back->refresh($client, $refresh, null);
            self::fail('The spent refresh token was accepted again.');
        } catch (OAuthError $oAuthError) {
            self::assertSame('invalid_grant', $oAuthError->error, 'The client signs in again.');
        }

        self::assertSame(['active' => false], $back->introspect($client, (string) $response['access_token']), 'Presented again, the spent token revokes its family.');
    }

    /**
     * A key management service that can be out of reach.
     */
    private function keyService(bool $down = false): SecretCipher
    {
        return new readonly class($down) implements SecretCipher {
            public function __construct(private bool $down)
            {
            }

            #[Override]
            public function seal(#[SensitiveParameter] string $plaintext, string $context): string
            {
                return 'kms.'.$plaintext;
            }

            #[Override]
            public function open(string $sealed, string $context): string
            {
                if ($this->down) {
                    throw new RuntimeException('The key management service is unreachable.');
                }

                return substr($sealed, 4);
            }

            #[Override]
            public function isEncrypted(string $sealed): bool
            {
                return true;
            }
        };
    }

    private function stored(string $refresh): IssuedToken
    {
        $token = $this->grants->token(IssuedToken::idOfRefresh($refresh));
        self::assertInstanceOf(IssuedToken::class, $token);

        return $token;
    }

    private function tokens(SecretCipher $cipher): Tokens
    {
        $keys = new SigningKeys($this->keyStore, $cipher, $this->settings, $this->services->clock, new LockFactory(new InMemoryStore()), $this->services->journal);

        return new Tokens($this->clients, $this->grants, $this->services->accounts, $keys, $this->settings, $this->services->clock, $this->services->journal, new InMemoryAccountSessionRepository());
    }

    private function client(): Client
    {
        [$client] = new ClientRegistry($this->clients, $this->services->clock, $this->settings, $this->services->journal)->register('app', 'App', [self::CALLBACK], [], ['offline_access']);

        return $client;
    }

    private function code(Account $account): string
    {
        $authorization = new Authorization($this->clients, $this->grants, $this->settings, $this->services->clock, $this->services->journal);
        $request = $authorization->parse(['response_type' => 'code', 'client_id' => 'app', 'redirect_uri' => self::CALLBACK, 'scope' => 'openid offline_access', 'code_challenge' => Pkce::challengeOf(self::VERIFIER), 'code_challenge_method' => 'S256']);

        $authorization->grantConsent($account, $request);

        return Query::get($authorization->issueCode($request, $account, $this->services->clock->now(), [], null), 'code');
    }
}
