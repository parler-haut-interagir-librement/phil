<?php

declare(strict_types=1);

namespace Phil\IdentityProviderFacebookBundle;

use Override;
use Phil\IdentityProviderFacebookBundle\Infrastructure\DependencyInjection\FacebookServices;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * Sign-in with Facebook for `phil/identity-provider-bundle`: Facebook as a federated provider of its module `external`.
 *
 * ```yaml
 * phil_identity_provider_facebook:
 *     client_id: '%env(FACEBOOK_CLIENT_ID)%'
 *     client_secret: '%env(FACEBOOK_CLIENT_SECRET)%'
 * ```
 *
 * @phpstan-import-type Config from FacebookServices
 */
final class PhilIdentityProviderFacebookBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = FacebookServices::ALIAS;

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')->info("Registers the bundle's services.")->defaultTrue()->end()
                ->scalarNode('client_id')->info('The app ID of the application at Facebook, such as "1234567890123456".')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('client_secret')->info('Its secret, from Symfony secrets: "%env(FACEBOOK_CLIENT_SECRET)%".')->isRequired()->cannotBeEmpty()->end()
                ->booleanNode('profile')->info("Whether the person's name is handed to the bundle; only the address by default.")->defaultFalse()->end()
                ->integerNode('attempt_lifetime')->info('The seconds a sign-in waits for Facebook to send the person back.')->min(60)->max(3600)->defaultValue(600)->end()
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
        FacebookServices::register($builder, $config);
    }
}
