<?php

declare(strict_types=1);

namespace Phil\DelegatedAccountsBundle;

use Override;
use Phil\DelegatedAccounts\DelegatedAccounts;
use Phil\DelegatedAccountsBundle\Infrastructure\DependencyInjection\DelegatedAccountsServices;
use Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\DbalActingStore;
use Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\DbalDelegationStore;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/**
 * `phil/delegated-accounts` in a Symfony application, from its configuration:
 *
 * ```yaml
 * phil_delegated_accounts:
 *     store: dbal
 *     acting_store: dbal
 *     minors: App\Membership\Minors
 * ```
 *
 * The bundle wires the delegations and the accounts each session acts for in two tables of a DBAL connection that
 * join the schema the ORM generates, `DelegatedAccounts`, the switch listeners, the `Delegations` port of
 * phil/identity-provider-bundle when it is installed, and the `phil:delegated-accounts:purge-sessions` command.
 */
final class PhilDelegatedAccountsBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_delegated_accounts';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()->children()
            ->scalarNode('store')
                ->info('Where the delegations live: "dbal", a table of a DBAL connection; "memory", one process; or the id of a service implementing DelegationStore.')
                ->defaultValue(DelegatedAccountsServices::STORE_DBAL)
                ->cannotBeEmpty()
            ->end()
            ->scalarNode('acting_store')
                ->info('Where the accounts each session acts for live: "dbal", a table of a DBAL connection; "memory", one process; or the id of a service implementing ActingStore.')
                ->defaultValue(DelegatedAccountsServices::STORE_DBAL)
                ->cannotBeEmpty()
            ->end()
            ->arrayNode('dbal')
                ->info('The DBAL stores: their connection and their tables, added to the schema the ORM generates.')
                ->addDefaultsIfNotSet()
                ->children()
                    ->scalarNode('connection')->defaultValue('default')->cannotBeEmpty()->end()
                    ->scalarNode('delegation_table')->defaultValue(DbalDelegationStore::TABLE)->cannotBeEmpty()->end()
                    ->scalarNode('session_table')->defaultValue(DbalActingStore::TABLE)->cannotBeEmpty()->end()
                ->end()
            ->end()
            ->scalarNode('clock')
                ->info('Service id of the PSR-20 clock that dates the acting chains and the purge.')
                ->defaultValue('clock')
                ->cannotBeEmpty()
            ->end()
            ->integerNode('chain_limit')
                ->info('How many accounts a session may act through, one after the other: keep it equal to oidc.actor_chain_limit of phil/identity-provider-bundle.')
                ->defaultValue(1)
                ->min(1)
                ->max(DelegatedAccounts::MAX_CHAIN_LIMIT)
            ->end()
            ->arrayNode('withheld_rights')
                ->info('The rights a delegate holds only when the grant names them: paying, erasing the account and signing in as its holder by default.')
                ->scalarPrototype()->cannotBeEmpty()->end()
                ->defaultValue(DelegatedAccounts::WITHHELD_RIGHTS)
            ->end()
            ->scalarNode('sign_in_right')
                ->info('The right a delegation names, without a context, for its actor to sign in as the subject through phil/identity-provider-bundle.')
                ->defaultValue(DelegatedAccounts::SIGN_IN_RIGHT)
                ->cannotBeEmpty()
            ->end()
            ->scalarNode('minors')
                ->info("Service id of the application's Minors: whether an account belongs to a minor, for the guardians' delegations. Without it, no guardian's delegation holds.")
                ->defaultNull()
            ->end()
            ->scalarNode('session_lifetime')
                ->info('The ISO 8601 duration after which phil:delegated-accounts:purge-sessions forgets an acting chain.')
                ->defaultValue('P30D')
                ->cannotBeEmpty()
            ->end()
            ->booleanNode('identity_provider')
                ->info('Whether the delegations answer the Delegations port of phil/identity-provider-bundle, when it is installed: its tokens then name the actor in the act claim.')
                ->defaultTrue()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @phpstan-var array{store: string, acting_store: string, dbal: array{connection: string, delegation_table: string, session_table: string}, clock: string, chain_limit: int, withheld_rights: list<string>, sign_in_right: string, minors: string|null, session_lifetime: string, identity_provider: bool} $config */
        DelegatedAccountsServices::register($builder, $config);
    }
}
