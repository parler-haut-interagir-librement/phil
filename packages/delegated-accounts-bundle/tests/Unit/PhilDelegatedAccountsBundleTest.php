<?php

declare(strict_types=1);

namespace Phil\DelegatedAccountsBundle\Tests\Unit;

use DateInterval;
use Phil\DelegatedAccounts\Contract\ActingStore;
use Phil\DelegatedAccounts\Contract\DelegationStore;
use Phil\DelegatedAccounts\Contract\SwitchListener;
use Phil\DelegatedAccounts\DelegatedAccounts;
use Phil\DelegatedAccounts\InMemoryActingStore;
use Phil\DelegatedAccounts\InMemoryDelegationStore;
use Phil\DelegatedAccounts\NoMinors;
use Phil\DelegatedAccountsBundle\Infrastructure\Console\PurgeSessionsCommand;
use Phil\DelegatedAccountsBundle\Infrastructure\DependencyInjection\DelegatedAccountsServices;
use Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\DbalActingStore;
use Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\DbalDelegationStore;
use Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\DelegatedAccountsSchemaListener;
use Phil\DelegatedAccountsBundle\Infrastructure\IdentityProvider\AccountDelegations;
use Phil\DelegatedAccountsBundle\Infrastructure\Listener\SwitchListeners;
use Phil\DelegatedAccountsBundle\PhilDelegatedAccountsBundle;
use Phil\IdentityProviderBundle\Application\Contract\Delegations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilDelegatedAccountsBundle::class)]
#[CoversClass(DelegatedAccountsServices::class)]
final class PhilDelegatedAccountsBundleTest extends TestCase
{
    public function testTheDefaultsKeepBothStoresInTheDatabaseAndAnswerTheIdentityProvider(): void
    {
        $container = $this->load([]);

        self::assertSame('phil_delegated_accounts', $this->extension()->getAlias());
        self::assertSame(
            ['service_container', DbalDelegationStore::class, DbalActingStore::class, DelegatedAccountsSchemaListener::class, SwitchListeners::class, DelegatedAccounts::class, AccountDelegations::class, PurgeSessionsCommand::class],
            array_keys($container->getDefinitions()),
        );

        $connection = new Reference('doctrine.dbal.default_connection');
        self::assertEquals([$connection, 'phil_delegation'], $container->getDefinition(DbalDelegationStore::class)->getArguments());
        self::assertEquals([$connection, new Reference('clock'), 'phil_delegation_session'], $container->getDefinition(DbalActingStore::class)->getArguments());
        self::assertSame(DbalDelegationStore::class, (string) $container->getAlias(DelegationStore::class));
        self::assertSame(DbalActingStore::class, (string) $container->getAlias(ActingStore::class));

        $listener = $container->getDefinition(DelegatedAccountsSchemaListener::class);
        self::assertEquals([$connection, new Reference(DbalDelegationStore::class), new Reference(DbalActingStore::class)], $listener->getArguments());
        self::assertSame(['doctrine.event_listener' => [['event' => 'postGenerateSchema', 'connection' => 'default']]], $listener->getTags());

        self::assertEquals([new TaggedIteratorArgument('phil_delegated_accounts.switch_listener')], $container->getDefinition(SwitchListeners::class)->getArguments());
        self::assertSame(['phil_delegated_accounts.switch_listener' => [[]]], $container->getAutoconfiguredInstanceof()[SwitchListener::class]->getTags());

        $accounts = $container->getDefinition(DelegatedAccounts::class);
        self::assertTrue($accounts->isPublic());
        self::assertEquals(
            [new Reference(DelegationStore::class), new Reference(ActingStore::class), new Definition(NoMinors::class), new Reference(SwitchListeners::class), 1, ['account.erase', 'identity.sign-in', 'payment']],
            $accounts->getArguments(),
        );

        self::assertEquals([new Reference(DelegatedAccounts::class), 'identity.sign-in'], $container->getDefinition(AccountDelegations::class)->getArguments());
        self::assertSame(AccountDelegations::class, (string) $container->getAlias(Delegations::class));

        $purge = $container->getDefinition(PurgeSessionsCommand::class);
        self::assertEquals([new Reference(DbalActingStore::class), new Reference('clock'), new Definition(DateInterval::class, ['P30D'])], $purge->getArguments());
        self::assertSame(['console.command' => [[]]], $purge->getTags());
    }

    public function testTheConfigurationReachesTheServices(): void
    {
        $container = $this->load([
            'dbal' => ['connection' => 'accounts', 'delegation_table' => 'app_delegation', 'session_table' => 'app_acting'],
            'clock' => 'app.clock',
            'chain_limit' => 3,
            'withheld_rights' => ['payment', 'account.close', 'payment'],
            'sign_in_right' => 'sso.open',
            'minors' => 'app.minors',
            'session_lifetime' => 'PT12H',
        ]);

        $connection = new Reference('doctrine.dbal.accounts_connection');
        self::assertEquals([$connection, 'app_delegation'], $container->getDefinition(DbalDelegationStore::class)->getArguments());
        self::assertEquals([$connection, new Reference('app.clock'), 'app_acting'], $container->getDefinition(DbalActingStore::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'accounts']], $container->getDefinition(DelegatedAccountsSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertEquals(
            [new Reference(DelegationStore::class), new Reference(ActingStore::class), new Reference('app.minors'), new Reference(SwitchListeners::class), 3, ['account.close', 'payment']],
            $container->getDefinition(DelegatedAccounts::class)->getArguments(),
        );
        self::assertSame('sso.open', $container->getDefinition(AccountDelegations::class)->getArgument(1));
        self::assertEquals([new Reference(DbalActingStore::class), new Reference('app.clock'), new Definition(DateInterval::class, ['PT12H'])], $container->getDefinition(PurgeSessionsCommand::class)->getArguments());
    }

    public function testNoRightMayBeWithheld(): void
    {
        $container = $this->load(['withheld_rights' => []]);

        self::assertSame([], $container->getDefinition(DelegatedAccounts::class)->getArgument(5));
    }

    public function testStoresInMemoryNeedNoDatabase(): void
    {
        $container = $this->load(['store' => 'memory', 'acting_store' => 'memory', 'identity_provider' => false]);

        self::assertSame(
            ['service_container', InMemoryDelegationStore::class, InMemoryActingStore::class, SwitchListeners::class, DelegatedAccounts::class],
            array_keys($container->getDefinitions()),
        );
        self::assertSame(InMemoryDelegationStore::class, (string) $container->getAlias(DelegationStore::class));
        self::assertSame(InMemoryActingStore::class, (string) $container->getAlias(ActingStore::class));
        self::assertFalse($container->hasAlias(Delegations::class));
    }

    public function testTheApplicationsStoresAreAliased(): void
    {
        $container = $this->load(['store' => 'app.delegations', 'acting_store' => 'app.sessions']);

        self::assertSame('app.delegations', (string) $container->getAlias(DelegationStore::class));
        self::assertSame('app.sessions', (string) $container->getAlias(ActingStore::class));
        self::assertFalse($container->hasDefinition(DelegatedAccountsSchemaListener::class));
        self::assertFalse($container->hasDefinition(PurgeSessionsCommand::class));
    }

    public function testTheSchemaListenerAddsOnlyTheTableOfTheDatabaseStore(): void
    {
        $delegations = $this->load(['acting_store' => 'memory']);

        self::assertEquals([new Reference('doctrine.dbal.default_connection'), new Reference(DbalDelegationStore::class), null], $delegations->getDefinition(DelegatedAccountsSchemaListener::class)->getArguments());
        self::assertFalse($delegations->hasDefinition(PurgeSessionsCommand::class));

        $sessions = $this->load(['store' => 'memory']);

        self::assertEquals([new Reference('doctrine.dbal.default_connection'), null, new Reference(DbalActingStore::class)], $sessions->getDefinition(DelegatedAccountsSchemaListener::class)->getArguments());
        self::assertTrue($sessions->hasDefinition(PurgeSessionsCommand::class));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidConfigurations(): iterable
    {
        yield 'a table name with a quote' => [['dbal' => ['delegation_table' => 'delegation"; DROP TABLE x']], 'phil_delegated_accounts.dbal.delegation_table: "delegation"; DROP TABLE x" is not a table name'];
        yield 'a session table starting with a digit' => [['dbal' => ['session_table' => '1sessions']], 'phil_delegated_accounts.dbal.session_table: "1sessions" is not a table name'];
        yield 'a withheld right that breaks its rule' => [['withheld_rights' => ['Payment Now']], 'phil_delegated_accounts.withheld_rights: The delegation is invalid'];
        yield 'a sign-in right that breaks its rule' => [['sign_in_right' => 'Sign In'], 'phil_delegated_accounts.sign_in_right: The delegation is invalid'];
        yield 'a lifetime that is not a duration' => [['session_lifetime' => '30 days'], 'phil_delegated_accounts.session_lifetime: "30 days" is not an ISO 8601 duration such as P30D.'];
        yield 'an empty lifetime' => [['session_lifetime' => 'P0D'], 'phil_delegated_accounts.session_lifetime must be longer than nothing.'];
        yield 'a chain of no account' => [['chain_limit' => 0], 'phil_delegated_accounts.chain_limit'];
        yield 'a chain longer than the act claim allows' => [['chain_limit' => 6], 'phil_delegated_accounts.chain_limit'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('invalidConfigurations')]
    public function testAnInvalidConfigurationFailsTheBuild(array $config, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->load($config);
    }

    public function testTheShortestAndLongestChainsAreAccepted(): void
    {
        self::assertSame(1, $this->load(['chain_limit' => 1])->getDefinition(DelegatedAccounts::class)->getArgument(4));
        self::assertSame(5, $this->load(['chain_limit' => 5])->getDefinition(DelegatedAccounts::class)->getArgument(4));
    }

    public function testAShortLifetimeIsAccepted(): void
    {
        self::assertEquals(new Definition(DateInterval::class, ['PT1S']), $this->load(['session_lifetime' => 'PT1S'])->getDefinition(PurgeSessionsCommand::class)->getArgument(2));
    }

    /**
     * @param array<string, mixed> $config
     */
    private function load(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $this->extension()->load([$config], $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilDelegatedAccountsBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
