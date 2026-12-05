<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle;

use Override;
use Phil\IdentityProviderAppleBundle\Application\AppleSettings;
use Phil\IdentityProviderAppleBundle\Infrastructure\DependencyInjection\AppleServices;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * Sign in with Apple for `phil/identity-provider-bundle`: Apple as a federated provider of its module `external`, on
 * Symfony's OpenID Connect pieces, with a client secret the team signs at each request, and a receiver of Apple's
 * server-to-server notifications that closes the sessions of the account linked to an Apple ID whose consent was
 * revoked or which was deleted.
 *
 * ```yaml
 * phil_identity_provider_apple:
 *     services_id: 'com.example.web'
 *     team_id: 'ABCDE12345'
 *     key_id: 'FGHIJ67890'
 *     team_key: '%env(APPLE_TEAM_KEY)%'
 * ```
 *
 * @phpstan-import-type Config from AppleServices
 */
final class PhilIdentityProviderAppleBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = AppleServices::ALIAS;

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->validate()
                ->ifTrue(static fn (array $config): bool => (null === ($config['team_key'] ?? null)) === (null === ($config['team_key_service'] ?? null)))
                ->thenInvalid('Give the team key either as "team_key", from Symfony secrets, or as "team_key_service", not both.')
            ->end()
            ->children()
                ->booleanNode('enabled')->info("Registers the bundle's services.")->defaultTrue()->end()
                ->scalarNode('services_id')->info('The Services ID of the web sign-in at Apple, its client ID, such as "com.example.web".')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('team_id')->info('The ID of the team at Apple, ten characters.')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('key_id')->info('The ID of the team key that signs the client secret, ten characters.')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('team_key')
                    ->info('The PEM of the team key (.p8), from Symfony secrets: "%env(APPLE_TEAM_KEY)%"; never the key itself.')
                    ->defaultNull()
                    ->validate()
                        ->ifTrue(static fn (mixed $key): bool => \is_string($key) && str_contains($key, 'PRIVATE KEY'))
                        ->thenInvalid('The team key goes in Symfony secrets, "%%env(APPLE_TEAM_KEY)%%", never in the configuration.')
                    ->end()
                ->end()
                ->scalarNode('team_key_service')->info('The service of a TeamKeyInterface that signs with a key kept in a KMS or an HSM, in place of "team_key".')->defaultNull()->end()
                ->arrayNode('scopes')
                    ->info('The scopes asked for, among "name" and "email".')
                    ->enumPrototype()->values(AppleSettings::SCOPES)->end()
                    ->defaultValue(AppleSettings::SCOPES)
                ->end()
                ->integerNode('clock_skew')->info("The seconds Apple's clock may differ from the application's.")->min(0)->max(300)->defaultValue(60)->end()
                ->integerNode('attempt_lifetime')->info('The seconds a sign-in waits for Apple to send the person back.')->min(60)->max(3600)->defaultValue(600)->end()
                ->scalarNode('cache_pool')->info("The cache pool, shared by the servers, of Apple's discovery document and keys, of the sign-ins waiting and of the notifications received.")->cannotBeEmpty()->defaultValue('cache.app')->end()
                ->scalarNode('http_client')->info('The HTTP client Apple is called with, wrapped by phil/safe-http; its own by default.')->defaultNull()->end()
                ->scalarNode('clock')->info('The PSR-20 clock of the time checks.')->cannotBeEmpty()->defaultValue('clock')->end()
                ->arrayNode('notifications')
                    ->info("The receiver of Apple's server-to-server notifications.")
                    ->addDefaultsIfNotSet()
                    ->validate()
                        ->ifTrue(static fn (array $notifications): bool => true === $notifications['enabled'] && [] === $notifications['audiences'])
                        ->thenInvalid('List in "notifications.audiences" the identifiers Apple\'s notifications are meant for: the primary App ID the Services ID is grouped under.')
                    ->end()
                    ->children()
                        ->booleanNode('enabled')->info('Whether the endpoint receives notifications.')->defaultFalse()->end()
                        ->arrayNode('audiences')->info('The identifiers a notification may be meant for, required when the receiver is on: the primary App ID the Services ID is grouped under.')->scalarPrototype()->cannotBeEmpty()->end()->end()
                        ->integerNode('max_age')->info('The seconds a notification may be old; its identifier is kept as long.')->min(60)->max(2_592_000)->defaultValue(86_400)->end()
                        ->booleanNode('unlink_on_consent_revoked')->info('Whether "consent-revoked" also unlinks the Apple ID from its account.')->defaultFalse()->end()
                        ->booleanNode('unlink_on_account_deleted')->info('Whether "account-deleted" also unlinks the Apple ID from its account.')->defaultTrue()->end()
                        ->scalarNode('lock_factory')->info('The lock factory, on a store shared by the servers, that makes the reservation of a notification atomic.')->cannotBeEmpty()->defaultValue('lock.factory')->end()
                    ->end()
                ->end()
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
        AppleServices::register($builder, $config);
    }
}
