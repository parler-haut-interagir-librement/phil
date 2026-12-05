<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Tests\Fixture;

use Phil\IdentityProviderAppleBundle\Application\AppleClaims;
use Phil\IdentityProviderAppleBundle\Application\AppleKeys;
use Phil\IdentityProviderAppleBundle\Application\AppleSettings;
use Phil\IdentityProviderAppleBundle\Application\AppleSignIn;
use Phil\IdentityProviderAppleBundle\Application\AppleTokenVerifier;
use Phil\IdentityProviderAppleBundle\Application\ClientSecret;
use Phil\IdentityProviderAppleBundle\Application\Contract\TeamKeyInterface;
use Phil\IdentityProviderAppleBundle\Application\SignInAttempts;
use Phil\IdentityProviderAppleBundle\Infrastructure\Signing\PemTeamKey;
use Phil\Url\Url;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Security\Http\Authenticator\Oidc\OidcClient;
use Symfony\Component\Security\Http\Authenticator\Oidc\OidcIdToken;
use Symfony\Component\Security\Http\Oidc\OidcDiscovery;

/**
 * A sign-in with the local Apple, as the bundle's services build it, with a pool and a clock at `FakeApple::NOW`.
 */
final readonly class SignInHarness
{
    public const string CALLBACK = 'https://example.com/login/with/apple/callback';

    public FakeApple $apple;

    public MockClock $clock;

    public ArrayAdapter $pool;

    public RecordingLogger $logger;

    public AppleSignIn $signIn;

    public function __construct(
        AppleSettings $settings = new AppleSettings(FakeApple::SERVICES_ID, FakeApple::TEAM_ID, FakeApple::KEY_ID),
        bool $logging = true,
        ?ArrayAdapter $pool = null,
        ?TeamKeyInterface $teamKey = null,
    ) {
        $this->apple = new FakeApple();
        $this->clock = new MockClock('@'.FakeApple::NOW);
        $this->pool = $pool ?? new ArrayAdapter();
        $this->logger = new RecordingLogger();
        $transport = $this->apple->transport();
        $discovery = new OidcDiscovery($transport, new ArrayAdapter(), AppleSettings::DISCOVERY_URL, AppleSettings::ISSUER, 86_400, 'test.discovery', ['authorization_endpoint', 'token_endpoint']);

        $this->signIn = new AppleSignIn(
            $discovery,
            new OidcClient($transport, $discovery, $settings->servicesId, new ClientSecret($settings, $teamKey ?? new PemTeamKey(FakeApple::teamKey()), $this->clock)),
            new AppleTokenVerifier(new AppleKeys($transport, new ArrayAdapter(), $this->clock)),
            new OidcIdToken($this->clock, $settings->clockSkew),
            $settings,
            new AppleClaims($settings),
            new SignInAttempts($this->pool, $settings->attemptLifetime),
            $this->clock,
            $logging ? $this->logger : null,
        );
    }

    /**
     * Starts a sign-in, and gives the parameters of the authorization request and the browser cookie.
     *
     * @return array{0: array<array-key, mixed>, 1: string}
     */
    public function start(?string $browser = null): array
    {
        $redirect = $this->signIn->start($browser, self::CALLBACK);
        parse_str((string) Url::fromString($redirect->url)->query, $parameters);

        return [$parameters, $redirect->browser];
    }

    /**
     * Starts a sign-in and has the local Apple answer it with an ID token of these claims.
     *
     * @param array<string, mixed> $overrides
     *
     * @return array{state: string, nonce: string, browser: string}
     */
    public function answerWith(array $overrides = []): array
    {
        [$parameters, $browser] = $this->start();
        $state = \is_string($parameters['state'] ?? null) ? $parameters['state'] : '';
        $nonce = \is_string($parameters['nonce'] ?? null) ? $parameters['nonce'] : '';
        $this->apple->idToken = FakeApple::sign(FakeApple::claims($nonce, $overrides));

        return ['state' => $state, 'nonce' => $nonce, 'browser' => $browser];
    }
}
