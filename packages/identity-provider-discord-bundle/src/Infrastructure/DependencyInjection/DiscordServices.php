<?php

declare(strict_types=1);

namespace Phil\IdentityProviderDiscordBundle\Infrastructure\DependencyInjection;

use Phil\IdentityProviderDiscordBundle\Application\Contract\DiscordApi;
use Phil\IdentityProviderDiscordBundle\Application\DiscordProfile;
use Phil\IdentityProviderDiscordBundle\Application\DiscordSettings;
use Phil\IdentityProviderDiscordBundle\Application\DiscordSignIn;
use Phil\IdentityProviderDiscordBundle\Application\SignInAttempts;
use Phil\IdentityProviderDiscordBundle\Infrastructure\Federation\DiscordProvider;
use Phil\IdentityProviderDiscordBundle\Infrastructure\Http\SafeDiscordApi;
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
final readonly class DiscordServices
{
    public const string ALIAS = 'phil_identity_provider_discord';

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
            new Definition(Limits::class)->setFactory([SafeDiscordApi::class, 'limits']),
        ]);
        $container->register(DiscordApi::class, SafeDiscordApi::class)
            ->setArguments([$client, $config['client_id'], $config['client_secret']])
            ->addTag('kernel.reset', ['method' => 'reset']);
        $container->register(DiscordSettings::class, DiscordSettings::class)
            ->setArguments([$config['client_id'], $config['profile'], $config['attempt_lifetime']]);
        $container->register(DiscordSignIn::class, DiscordSignIn::class)->setArguments([
            new Reference(DiscordApi::class),
            new Reference(DiscordSettings::class),
            new Definition(DiscordProfile::class, [new Reference(DiscordSettings::class)]),
            new Definition(SignInAttempts::class),
            new Reference($config['clock']),
            new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]);
        $container->register(DiscordProvider::class, DiscordProvider::class)
            ->setArguments([new Reference(DiscordSignIn::class)])
            ->addTag(self::PROVIDER_TAG);
    }
}
