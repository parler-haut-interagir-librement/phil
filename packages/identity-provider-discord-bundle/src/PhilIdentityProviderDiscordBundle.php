<?php

declare(strict_types=1);

namespace Phil\IdentityProviderDiscordBundle;

use Override;
use Phil\IdentityProviderDiscordBundle\Infrastructure\DependencyInjection\DiscordServices;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * Sign-in with Discord for `phil/identity-provider-bundle`: Discord as a federated provider of its module `external`.
 *
 * ```yaml
 * phil_identity_provider_discord:
 *     client_id: '%env(DISCORD_CLIENT_ID)%'
 *     client_secret: '%env(DISCORD_CLIENT_SECRET)%'
 * ```
 *
 * @phpstan-import-type Config from DiscordServices
 */
final class PhilIdentityProviderDiscordBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = DiscordServices::ALIAS;

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')->info("Registers the bundle's services.")->defaultTrue()->end()
                ->scalarNode('client_id')->info('The client ID of the application at Discord, such as "157730590492196864".')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('client_secret')->info('Its secret, from Symfony secrets: "%env(DISCORD_CLIENT_SECRET)%".')->isRequired()->cannotBeEmpty()->end()
                ->booleanNode('profile')->info("Whether the person's name is handed to the bundle; only the address by default.")->defaultFalse()->end()
                ->integerNode('attempt_lifetime')->info('The seconds a sign-in waits for Discord to send the person back.')->min(60)->max(3600)->defaultValue(600)->end()
                ->scalarNode('http_client')->info('The HTTP client Discord is called with, wrapped by phil/safe-http; its own by default.')->defaultNull()->end()
                ->scalarNode('clock')->info('The PSR-20 clock of the time checks.')->cannotBeEmpty()->defaultValue('clock')->end()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (true !== $config['enabled']) {
            return;
        }

        /** @var Config $config */
        DiscordServices::register($builder, $config);
    }
}
