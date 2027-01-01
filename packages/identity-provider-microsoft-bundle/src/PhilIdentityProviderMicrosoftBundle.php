<?php

declare(strict_types=1);

namespace Phil\IdentityProviderMicrosoftBundle;

use Override;
use Phil\IdentityProviderMicrosoftBundle\Infrastructure\DependencyInjection\MicrosoftServices;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * Sign-in with Microsoft for `phil/identity-provider-bundle`: Microsoft as a federated provider of its module `external`.
 *
 * ```yaml
 * phil_identity_provider_microsoft:
 *     client_id: '%env(MICROSOFT_CLIENT_ID)%'
 *     client_secret: '%env(MICROSOFT_CLIENT_SECRET)%'
 * ```
 *
 * @phpstan-import-type Config from MicrosoftServices
 */
final class PhilIdentityProviderMicrosoftBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = MicrosoftServices::ALIAS;

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')->info("Registers the bundle's services.")->defaultTrue()->end()
                ->scalarNode('client_id')->info('The application (client) ID of the registration at Microsoft, a GUID.')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('client_secret')->info('Its secret, from Symfony secrets: "%env(MICROSOFT_CLIENT_SECRET)%".')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('tenant')->info('Whose accounts sign in: "common" for any Microsoft account, "organizations" for work and school accounts, "consumers" for personal ones, or the ID of one tenant.')->cannotBeEmpty()->defaultValue('common')->end()
                ->booleanNode('profile')->info("Whether the person's name is handed to the bundle; only the address by default.")->defaultFalse()->end()
                ->enumNode('prompt')->info('The prompt Microsoft shows; none leaves it to Microsoft.')->values([null, 'login', 'consent', 'select_account'])->defaultValue('select_account')->end()
                ->integerNode('attempt_lifetime')->info('The seconds a sign-in waits for Microsoft to send the person back.')->min(60)->max(3600)->defaultValue(600)->end()
                ->integerNode('clock_skew')->info('The seconds of difference allowed between the clocks.')->min(0)->max(300)->defaultValue(60)->end()
                ->scalarNode('http_client')->info('The HTTP client Microsoft is called with, wrapped by phil/safe-http; its own by default.')->defaultNull()->end()
                ->scalarNode('cache_pool')->info("The cache pool of Microsoft's discovery document and keys.")->cannotBeEmpty()->defaultValue('cache.app')->end()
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
        MicrosoftServices::register($builder, $config);
    }
}
