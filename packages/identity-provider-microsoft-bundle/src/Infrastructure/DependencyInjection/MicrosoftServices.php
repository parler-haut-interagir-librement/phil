<?php

declare(strict_types=1);

namespace Phil\IdentityProviderMicrosoftBundle\Infrastructure\DependencyInjection;

use Phil\IdentityProviderMicrosoftBundle\Application\MicrosoftClaims;
use Phil\IdentityProviderMicrosoftBundle\Application\MicrosoftSettings;
use Phil\IdentityProviderMicrosoftBundle\Application\MicrosoftSignIn;
use Phil\IdentityProviderMicrosoftBundle\Application\SignInAttempts;
use Phil\IdentityProviderMicrosoftBundle\Infrastructure\Cache\MicrosoftSigningKeys;
use Phil\IdentityProviderMicrosoftBundle\Infrastructure\Federation\MicrosoftProvider;
use Phil\IdentityProviderMicrosoftBundle\Infrastructure\Http\SafeHttpTransport;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\SafeHttpClient;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Security\Http\Authenticator\Oidc\OidcClient;
use Symfony\Component\Security\Http\Authenticator\Oidc\OidcIdToken;
use Symfony\Component\Security\Http\Authenticator\Oidc\OidcSignatureVerifier;
use Symfony\Component\Security\Http\OAuth2\ClientAuthentication\ClientSecretBasic;
use Symfony\Component\Security\Http\Oidc\OidcDiscovery;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The services of the bundle, from its processed configuration: Symfony's OpenID Connect pieces over phil/safe-http, and
 * the provider of the bundle's module `external`.
 *
 * @phpstan-type Config array{client_id: string, client_secret: string, tenant: string, profile: bool, prompt: ?string, attempt_lifetime: int, clock_skew: int, http_client: ?string, cache_pool: string, clock: string}
 */
final readonly class MicrosoftServices
{
    public const string ALIAS = 'phil_identity_provider_microsoft';

    /** The tag of the federated providers of `phil/identity-provider-bundle`. */
    public const string PROVIDER_TAG = 'phil_identity_provider.external_provider';

    /** The seconds the discovery document stays in the cache: Microsoft's endpoints do not move. */
    private const int DISCOVERY_TTL = 86_400;

    private function __construct()
    {
    }

    /**
     * @param Config $config
     */
    public static function register(ContainerBuilder $container, array $config): void
    {
        $client = new Definition(SafeHttpClient::class, [
            null === $config['http_client'] ? null : new Reference($config['http_client']),
            new Definition(Limits::class)->setFactory([SafeHttpTransport::class, 'limits']),
        ]);
        $container->register(SafeHttpTransport::class, SafeHttpTransport::class)
            ->setArguments([$client])
            ->addTag('kernel.reset', ['method' => 'reset']);
        $container->register(MicrosoftSettings::class, MicrosoftSettings::class)->setArguments([
            $config['client_id'],
            $config['tenant'],
            $config['profile'],
            $config['prompt'],
            $config['attempt_lifetime'],
            $config['clock_skew'],
        ]);
        $settings = new Reference(MicrosoftSettings::class);
        $container->register(self::ALIAS.'.discovery', OidcDiscovery::class)
            ->setFactory([self::class, 'discovery'])
            ->setArguments([new Reference(SafeHttpTransport::class), new Reference($config['cache_pool']), $settings])
            ->addTag('kernel.reset', ['method' => 'reset']);
        $discovery = new Reference(self::ALIAS.'.discovery');
        $container->register(MicrosoftSigningKeys::class, MicrosoftSigningKeys::class)
            ->setArguments([new Reference($config['cache_pool'])])
            ->addTag('kernel.reset', ['method' => 'reset']);
        $keys = new Reference(MicrosoftSigningKeys::class);
        $clock = new Reference($config['clock']);
        $container->register(MicrosoftSignIn::class, MicrosoftSignIn::class)->setArguments([
            $discovery,
            new Definition(OidcClient::class, [new Reference(SafeHttpTransport::class), $discovery, $config['client_id'], new Definition(ClientSecretBasic::class, [$config['client_secret']])]),
            new Definition(OidcSignatureVerifier::class, [$discovery, $keys, new Reference(SafeHttpTransport::class), ['RS256'], 3600, true, $clock]),
            $keys,
            new Definition(OidcIdToken::class, [$clock, $config['clock_skew']]),
            $settings,
            new Definition(MicrosoftClaims::class, [$settings]),
            new Definition(SignInAttempts::class),
            $clock,
            new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]);
        $container->register(MicrosoftProvider::class, MicrosoftProvider::class)
            ->setArguments([new Reference(MicrosoftSignIn::class)])
            ->addTag(self::PROVIDER_TAG);
    }

    /**
     * Built at run time, since the tenant may come from the environment.
     */
    public static function discovery(HttpClientInterface $client, CacheInterface $cache, MicrosoftSettings $settings): OidcDiscovery
    {
        return new OidcDiscovery($client, $cache, $settings->discoveryUrl(), $settings->announcedIssuer(), self::DISCOVERY_TTL, checkedEndpoints: ['authorization_endpoint', 'token_endpoint', 'jwks_uri']);
    }
}
