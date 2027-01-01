<?php

declare(strict_types=1);

namespace Phil\IdentityProviderXBundle;

use Override;
use Phil\IdentityProviderXBundle\Infrastructure\DependencyInjection\XServices;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * Sign-in with X for `phil/identity-provider-bundle`: X as a federated provider of its module `external`.
 *
 * ```yaml
 * phil_identity_provider_x:
 *     client_id: '%env(X_CLIENT_ID)%'
 *     client_secret: '%env(X_CLIENT_SECRET)%'
 * ```
 *
 * @phpstan-import-type Config from XServices
 */
final class PhilIdentityProviderXBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = XServices::ALIAS;

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')->info("Registers the bundle's services.")->defaultTrue()->end()
                ->scalarNode('client_id')->info('The OAuth 2.0 client ID of the application at X.')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('client_secret')->info('Its secret, from Symfony secrets: "%env(X_CLIENT_SECRET)%".')->isRequired()->cannotBeEmpty()->end()
                ->booleanNode('profile')->info("Whether the person's name is handed to the bundle; only the address by default.")->defaultFalse()->end()
                ->integerNode('attempt_lifetime')->info('The seconds a sign-in waits for X to send the person back.')->min(60)->max(3600)->defaultValue(600)->end()
                ->scalarNode('http_client')->info('The HTTP client X is called with, wrapped by phil/safe-http; its own by default.')->defaultNull()->end()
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
        XServices::register($builder, $config);
    }
}
