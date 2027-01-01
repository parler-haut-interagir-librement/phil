<?php

declare(strict_types=1);

namespace Phil\IdentityProviderFacebookBundle\Infrastructure\DependencyInjection;

use Phil\IdentityProviderFacebookBundle\Application\Contract\FacebookApi;
use Phil\IdentityProviderFacebookBundle\Application\FacebookProfile;
use Phil\IdentityProviderFacebookBundle\Application\FacebookSettings;
use Phil\IdentityProviderFacebookBundle\Application\FacebookSignIn;
use Phil\IdentityProviderFacebookBundle\Application\SignInAttempts;
use Phil\IdentityProviderFacebookBundle\Infrastructure\Federation\FacebookProvider;
use Phil\IdentityProviderFacebookBundle\Infrastructure\Http\SafeFacebookApi;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\SafeHttpClient;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * The services of the bundle, from its processed configuration.
 *
 * @phpstan-type Config array{client_id: string, client_secret: string, profile: bool, attempt_lifetime: int, clock: string}
 */
final readonly class FacebookServices
{
    public const string ALIAS = 'phil_identity_provider_facebook';

    /** The tag of the federated providers of `phil/identity-provider-bundle`. */
    public const string PROVIDER_TAG = 'phil_identity_provider.external_provider';

    private function __construct()
    {
    }

    /**
     * @param Config $config
     */
    public static function register(ContainerBuilder $container, array $config): void
    {
        // A client of its own, without a logger: Facebook takes the secret and the token in the address, which the
        // HTTP client of an application writes to its log and its profiler.
        $client = new Definition(SafeHttpClient::class, [
            null,
            new Definition(Limits::class)->setFactory([SafeFacebookApi::class, 'limits']),
        ]);
        $container->register(FacebookApi::class, SafeFacebookApi::class)
            ->setArguments([$client, $config['client_id'], $config['client_secret'], $config['profile']])
            ->addTag('kernel.reset', ['method' => 'reset']);
        $container->register(FacebookSettings::class, FacebookSettings::class)
            ->setArguments([$config['client_id'], $config['profile'], $config['attempt_lifetime']]);
        $container->register(FacebookSignIn::class, FacebookSignIn::class)->setArguments([
            new Reference(FacebookApi::class),
            new Reference(FacebookSettings::class),
            new Definition(FacebookProfile::class, [new Reference(FacebookSettings::class)]),
            new Definition(SignInAttempts::class),
            new Reference($config['clock']),
            new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]);
        $container->register(FacebookProvider::class, FacebookProvider::class)
            ->setArguments([new Reference(FacebookSignIn::class)])
            ->addTag(self::PROVIDER_TAG);
    }
}
