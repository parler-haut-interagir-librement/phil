<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle;

use DateInterval;
use DateTimeImmutable;
use Override;
use Phil\OwnershipTransfer\Exception\OwnershipTransferExceptionInterface;
use Phil\OwnershipTransfer\Identifier;
use Phil\OwnershipTransfer\InMemoryOwnerRegistry;
use Phil\OwnershipTransfer\InMemoryOwnershipTransferStore;
use Phil\OwnershipTransfer\OwnershipTransfers;
use Phil\OwnershipTransferBundle\Infrastructure\DependencyInjection\OwnershipTransferServices;
use Phil\OwnershipTransferBundle\Infrastructure\DependencyInjection\RequirementsPass;
use Phil\OwnershipTransferBundle\Infrastructure\Http\Access;
use Phil\OwnershipTransferBundle\Infrastructure\Http\Pages;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Throwable;

/**
 * The transfers of phil/ownership-transfer in a Symfony application: the `OwnershipTransfers` service on the
 * application's owner registry, its transfers in a Doctrine DBAL table that keeps one pending offer per resource, the
 * pages that offer, accept, decline, cancel and force behind Symfony's sudo mode, the offers expired by message, command
 * and schedule, and the export and the erasure of phil/privacy-bundle.
 *
 * ```yaml
 * phil_ownership_transfer:
 *     owners: App\Ownership\OwnerRegistry
 *     administrators: ['member-1']
 *     expire:
 *         schedule: true
 * ```
 */
final class PhilOwnershipTransferBundle extends AbstractBundle
{
    private const string TIME = '/^([01]\d|2[0-3]):[0-5]\d$/D';

    #[Override]
    protected string $extensionAlias = 'phil_ownership_transfer';

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new RequirementsPass());
    }

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->enumNode('store')
                    ->info('Where the transfers are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('connection')->info('The Doctrine DBAL connection of the table.')->cannotBeEmpty()->defaultValue('default')->end()
                ->scalarNode('owners')
                    ->info('The service that says who owns a resource and moves it, an OwnerRegistryInterface; the alias of that interface when null.')
                    ->defaultNull()
                ->end()
                ->scalarNode('policy')
                    ->info('The service that says who may receive, keep and force, a TransferPolicyInterface; the administrators and kept roles below when null.')
                    ->defaultNull()
                ->end()
                ->arrayNode('administrators')
                    ->info('The members who may move a resource without an offer, by their identifier; nobody when empty.')
                    ->scalarPrototype()
                        ->validate()->ifTrue(static fn (mixed $member): bool => !self::isValid(static fn (): string => Identifier::member(\is_string($member) ? $member : '')))->thenInvalid('An administrator is a member identifier of 1 to 191 bytes of printable UTF-8, never an email address; %s is not.')->end()
                    ->end()
                ->end()
                ->arrayNode('kept_roles')
                    ->info('The roles a former owner may keep, in the order the forms list them.')
                    ->scalarPrototype()
                        ->validate()->ifTrue(static fn (mixed $role): bool => !self::isValid(static fn (): string => Identifier::name(\is_string($role) ? $role : '', 'A role')))->thenInvalid('A role is 1 to 32 lowercase letters, digits, "_" or "-", starting with a letter; %s is not.')->end()
                    ->end()
                    ->defaultValue(['editor', 'viewer'])
                ->end()
                ->scalarNode('lifetime')
                    ->info('How long an offer waits for its answer, an ISO 8601 duration from one hour to thirty days.')
                    ->defaultValue(OwnershipTransfers::DEFAULT_LIFETIME)
                    ->validate()->ifTrue(static fn (mixed $lifetime): bool => !self::isLifetime($lifetime))->thenInvalid('The lifetime of an offer is an ISO 8601 duration from "PT1H" to "P30D"; %s is not.')->end()
                ->end()
                ->scalarNode('members')
                    ->info('The service that names the member signed in and the recipient of an offer, a MemberDirectoryInterface; the identifier of the Symfony user when null.')
                    ->defaultNull()
                ->end()
                ->enumNode('reauthentication')
                    ->info('How recent a sign-in an offer or a forced transfer needs, in the sudo mode of Symfony.')
                    ->values(Access::REAUTHENTICATION)
                    ->defaultValue(Access::REAUTHENTICATION[0])
                ->end()
                ->booleanNode('pages')->info('Whether the bundle registers its pages, with Twig and Symfony Security.')->defaultTrue()->end()
                ->scalarNode('layout')->info('The template the pages extend, which defines the blocks title and content.')->cannotBeEmpty()->defaultValue(Pages::DEFAULT_LAYOUT)->end()
                ->arrayNode('expire')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('schedule')
                            ->canBeEnabled()
                            ->children()
                                ->scalarNode('every')
                                    ->info('The period the offers whose time ran out are ended at, such as "1 hour" or "1 day".')
                                    ->defaultValue('1 hour')
                                    ->validate()->ifTrue(static fn (mixed $every): bool => !self::isPeriod($every))->thenInvalid('The period is a positive relative time, such as "1 hour" or "1 day"; %s is not.')->end()
                                ->end()
                                ->scalarNode('time')
                                    ->info('The UTC time of day, HH:MM, the first run starts at.')
                                    ->defaultValue('00:00')
                                    ->validate()->ifTrue(static fn (mixed $time): bool => !\is_string($time) || 1 !== preg_match(self::TIME, $time))->thenInvalid('The time is HH:MM, in UTC; %s is not.')->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('privacy')
                    ->info('Answers the export and the erasure of phil/privacy-bundle, when installed.')
                    ->canBeDisabled()
                ->end()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{store: string, connection: string, owners: ?string, policy: ?string, administrators: list<string>, kept_roles: list<string>, lifetime: string, members: ?string, reauthentication: string, pages: bool, layout: string, expire: array{schedule: array{enabled: bool, every: string, time: string}}, privacy: array{enabled: bool}} $config */
        OwnershipTransferServices::register($builder, $config);
    }

    /**
     * @param callable(): mixed $check a check of the library, which throws on a value it refuses
     */
    private static function isValid(callable $check): bool
    {
        try {
            $check();
        } catch (OwnershipTransferExceptionInterface) {
            return false;
        }

        return true;
    }

    /**
     * Whether the library takes the lifetime: it alone says how long an offer may last.
     */
    private static function isLifetime(mixed $lifetime): bool
    {
        return \is_string($lifetime) && self::isValid(static fn (): OwnershipTransfers => new OwnershipTransfers(
            new InMemoryOwnershipTransferStore(),
            new InMemoryOwnerRegistry(),
            new NativeClock(),
            lifetime: $lifetime,
        ));
    }

    private static function isPeriod(mixed $every): bool
    {
        try {
            $interval = \is_string($every) ? DateInterval::createFromDateString($every) : null;
        } catch (Throwable) {
            return false;
        }

        if (!$interval instanceof DateInterval) {
            return false;
        }

        $origin = new DateTimeImmutable('@0');

        return $origin->add($interval) > $origin;
    }
}
