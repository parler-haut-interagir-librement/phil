<?php

declare(strict_types=1);

namespace Phil\IdentityProviderXBundle\Infrastructure\DependencyInjection;

use Phil\IdentityProviderXBundle\Application\Contract\XApi;
use Phil\IdentityProviderXBundle\Application\SignInAttempts;
use Phil\IdentityProviderXBundle\Application\XProfile;
use Phil\IdentityProviderXBundle\Application\XSettings;
use Phil\IdentityProviderXBundle\Application\XSignIn;
use Phil\IdentityProviderXBundle\Infrastructure\Federation\XProvider;
use Phil\IdentityProviderXBundle\Infrastructure\Http\SafeXApi;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\SafeHttpClient;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * The services of the bundle, from its processed configuration.
 *
 * @phpstan-type Config array{client_id: string, client_secret: string, profile: bool, attempt_lifetime: int, http_client: ?string, clock: string}
 */
final readonly class XServices
{
    public const string ALIAS = 'phil_identity_provider_x';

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
        $client = new Definition(SafeHttpClient::class, [
            null === $config['http_client'] ? null : new Reference($config['http_client']),
            new Definition(Limits::class)->setFactory([SafeXApi::class, 'limits']),
        ]);
        $container->register(XApi::class, SafeXApi::class)
            ->setArguments([$client, $config['client_id'], $config['client_secret']])
            ->addTag('kernel.reset', ['method' => 'reset']);
        $container->register(XSettings::class, XSettings::class)
            ->setArguments([$config['client_id'], $config['profile'], $config['attempt_lifetime']]);
        $container->register(XSignIn::class, XSignIn::class)->setArguments([
            new Reference(XApi::class),
            new Reference(XSettings::class),
            new Definition(XProfile::class, [new Reference(XSettings::class)]),
            new Definition(SignInAttempts::class),
            new Reference($config['clock']),
            new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]);
        $container->register(XProvider::class, XProvider::class)
            ->setArguments([new Reference(XSignIn::class)])
            ->addTag(self::PROVIDER_TAG);
    }
}
