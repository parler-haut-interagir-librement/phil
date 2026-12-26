<?php

declare(strict_types=1);

namespace Phil\DelegatedAccountsBundle\Infrastructure\DependencyInjection;

use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Exception;
use InvalidArgumentException;
use Phil\DelegatedAccounts\Contract\ActingStore;
use Phil\DelegatedAccounts\Contract\DelegationStore;
use Phil\DelegatedAccounts\Contract\SwitchListener;
use Phil\DelegatedAccounts\DelegatedAccounts;
use Phil\DelegatedAccounts\Exception\InvalidDelegation;
use Phil\DelegatedAccounts\InMemoryActingStore;
use Phil\DelegatedAccounts\InMemoryDelegationStore;
use Phil\DelegatedAccounts\NoMinors;
use Phil\DelegatedAccounts\Rights;
use Phil\DelegatedAccountsBundle\Infrastructure\Console\PurgeSessionsCommand;
use Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\DbalActingStore;
use Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\DbalDelegationStore;
use Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\DelegatedAccountsSchemaListener;
use Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\TableName;
use Phil\DelegatedAccountsBundle\Infrastructure\IdentityProvider\AccountDelegations;
use Phil\DelegatedAccountsBundle\Infrastructure\Listener\SwitchListeners;
use Phil\IdentityProviderBundle\Application\Contract\Delegations;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * The services of the configuration: both stores — in the database, in memory, or the application's —, the schema
 * listener, `DelegatedAccounts`, the switch listeners, the adapter of phil/identity-provider-bundle's `Delegations`
 * port, and the purge of old acting chains.
 *
 * @phpstan-type Config array{
 *     store: string,
 *     acting_store: string,
 *     dbal: array{connection: string, delegation_table: string, session_table: string},
 *     clock: string,
 *     chain_limit: int,
 *     withheld_rights: list<string>,
 *     sign_in_right: string,
 *     minors: string|null,
 *     session_lifetime: string,
 *     identity_provider: bool,
 * }
 */
final class DelegatedAccountsServices
{
    /** The store that keeps its rows in a table of a DBAL connection. */
    public const string STORE_DBAL = 'dbal';

    /** The store that keeps its rows in memory, for tests and single runs. */
    public const string STORE_MEMORY = 'memory';

    /** The tag of the services told when a session switches, autoconfigured on `SwitchListener`. */
    public const string SWITCH_LISTENER_TAG = 'phil_delegated_accounts.switch_listener';

    /**
     * @param Config $config
     */
    public static function register(ContainerBuilder $container, array $config): void
    {
        $withheldRights = self::rights($config['withheld_rights'], 'withheld_rights');
        [$signInRight] = self::rights([$config['sign_in_right']], 'sign_in_right');
        $lifetime = self::lifetime($config['session_lifetime']);
        $connection = new Reference(\sprintf('doctrine.dbal.%s_connection', $config['dbal']['connection']));
        $delegationsInDatabase = self::STORE_DBAL === $config['store'];
        $sessionsInDatabase = self::STORE_DBAL === $config['acting_store'];

        if ($delegationsInDatabase) {
            $container->register(DbalDelegationStore::class, DbalDelegationStore::class)
                ->setArguments([$connection, self::table($config['dbal']['delegation_table'], 'delegation_table')]);
        }

        if ($sessionsInDatabase) {
            $container->register(DbalActingStore::class, DbalActingStore::class)
                ->setArguments([$connection, new Reference($config['clock']), self::table($config['dbal']['session_table'], 'session_table')]);
        }

        $container->setAlias(DelegationStore::class, self::store($container, $config['store'], DbalDelegationStore::class, InMemoryDelegationStore::class));
        $container->setAlias(ActingStore::class, self::store($container, $config['acting_store'], DbalActingStore::class, InMemoryActingStore::class));

        if (($delegationsInDatabase || $sessionsInDatabase) && class_exists(GenerateSchemaEventArgs::class)) {
            $container->register(DelegatedAccountsSchemaListener::class, DelegatedAccountsSchemaListener::class)
                ->setArguments([
                    $connection,
                    $delegationsInDatabase ? new Reference(DbalDelegationStore::class) : null,
                    $sessionsInDatabase ? new Reference(DbalActingStore::class) : null,
                ])
                ->addTag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $config['dbal']['connection']]);
        }

        $container->registerForAutoconfiguration(SwitchListener::class)->addTag(self::SWITCH_LISTENER_TAG);
        $container->register(SwitchListeners::class, SwitchListeners::class)
            ->setArguments([new TaggedIteratorArgument(self::SWITCH_LISTENER_TAG)]);

        $container->register(DelegatedAccounts::class, DelegatedAccounts::class)
            ->setArguments([
                new Reference(DelegationStore::class),
                new Reference(ActingStore::class),
                null === $config['minors'] ? new Definition(NoMinors::class) : new Reference($config['minors']),
                new Reference(SwitchListeners::class),
                $config['chain_limit'],
                $withheldRights,
            ])
            ->setPublic(true);

        if ($config['identity_provider'] && interface_exists(Delegations::class)) {
            $container->register(AccountDelegations::class, AccountDelegations::class)
                ->setArguments([new Reference(DelegatedAccounts::class), $signInRight]);
            $container->setAlias(Delegations::class, AccountDelegations::class);
        }

        if ($sessionsInDatabase && class_exists(Command::class)) {
            $container->register(PurgeSessionsCommand::class, PurgeSessionsCommand::class)
                ->setArguments([new Reference(DbalActingStore::class), new Reference($config['clock']), new Definition(DateInterval::class, [$lifetime])])
                ->addTag('console.command');
        }
    }

    /**
     * The store's service id: the DBAL store registered above, one in memory, or the application's.
     */
    private static function store(ContainerBuilder $container, string $store, string $dbal, string $memory): string
    {
        if (self::STORE_MEMORY === $store) {
            $container->register($memory, $memory);

            return $memory;
        }

        return self::STORE_DBAL === $store ? $dbal : $store;
    }

    private static function table(string $name, string $option): string
    {
        try {
            return TableName::checked($name);
        } catch (InvalidArgumentException $invalidArgumentException) {
            throw new InvalidConfigurationException(\sprintf('phil_delegated_accounts.dbal.%s: %s', $option, $invalidArgumentException->getMessage()), previous: $invalidArgumentException);
        }
    }

    /**
     * @param list<string> $rights
     *
     * @return ($rights is non-empty-list<string> ? non-empty-list<string> : list<string>)
     */
    private static function rights(array $rights, string $option): array
    {
        try {
            return Rights::normalize($rights);
        } catch (InvalidDelegation $invalidDelegation) {
            throw new InvalidConfigurationException(\sprintf('phil_delegated_accounts.%s: %s', $option, $invalidDelegation->getMessage()), previous: $invalidDelegation);
        }
    }

    /**
     * An ISO 8601 duration, read once so that a mistake fails the container build, and longer than nothing.
     */
    private static function lifetime(string $duration): string
    {
        try {
            $interval = new DateInterval($duration);
        } catch (Exception $exception) {
            throw new InvalidConfigurationException(\sprintf('phil_delegated_accounts.session_lifetime: "%s" is not an ISO 8601 duration such as P30D.', $duration), previous: $exception);
        }

        $epoch = new DateTimeImmutable('@0');

        if ($epoch->add($interval) <= $epoch) {
            throw new InvalidConfigurationException('phil_delegated_accounts.session_lifetime must be longer than nothing.');
        }

        return $duration;
    }
}
