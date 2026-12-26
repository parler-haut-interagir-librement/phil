<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Tests\Unit;

use Phil\OwnershipTransfer\Contract\OwnerRegistryInterface;
use Phil\OwnershipTransfer\Contract\OwnershipTransferStoreInterface;
use Phil\OwnershipTransfer\Contract\TransactionInterface;
use Phil\OwnershipTransfer\Contract\TransferPolicyInterface;
use Phil\OwnershipTransfer\InMemoryOwnershipTransferStore;
use Phil\OwnershipTransfer\NamedAdministrators;
use Phil\OwnershipTransfer\OwnershipTransfers;
use Phil\OwnershipTransferBundle\Application\Contract\MemberDirectoryInterface;
use Phil\OwnershipTransferBundle\Application\Message\ExpireOffers;
use Phil\OwnershipTransferBundle\Infrastructure\Console\ExpireCommand;
use Phil\OwnershipTransferBundle\Infrastructure\DependencyInjection\OwnershipTransferServices;
use Phil\OwnershipTransferBundle\Infrastructure\DependencyInjection\RequirementsPass;
use Phil\OwnershipTransferBundle\Infrastructure\Doctrine\DbalOwnershipTransferStore;
use Phil\OwnershipTransferBundle\Infrastructure\Doctrine\DbalTransaction;
use Phil\OwnershipTransferBundle\Infrastructure\Doctrine\OwnershipTransferSchemaListener;
use Phil\OwnershipTransferBundle\Infrastructure\Http\Access;
use Phil\OwnershipTransferBundle\Infrastructure\Http\OfferController;
use Phil\OwnershipTransferBundle\Infrastructure\Http\Pages;
use Phil\OwnershipTransferBundle\Infrastructure\Http\ResourceController;
use Phil\OwnershipTransferBundle\Infrastructure\Http\TransferGuard;
use Phil\OwnershipTransferBundle\Infrastructure\Messenger\ExpireOffersHandler;
use Phil\OwnershipTransferBundle\Infrastructure\Privacy\OwnershipTransferPrivacy;
use Phil\OwnershipTransferBundle\Infrastructure\Scheduler\OwnershipTransferSchedule;
use Phil\OwnershipTransferBundle\Infrastructure\Security\TokenMemberDirectory;
use Phil\OwnershipTransferBundle\PhilOwnershipTransferBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilOwnershipTransferBundle::class)]
#[CoversClass(OwnershipTransferServices::class)]
final class PhilOwnershipTransferBundleTest extends TestCase
{
    private const array TWIG = ['TwigBundle' => TwigBundle::class];

    public function testTheAlias(): void
    {
        self::assertSame('phil_ownership_transfer', $this->extension()->getAlias());
    }

    public function testTheDoctrineStoreNamedOutright(): void
    {
        self::assertTrue($this->load([['store' => 'doctrine']])->hasDefinition(DbalOwnershipTransferStore::class));
    }

    public function testTheBuildAddsTheRequirements(): void
    {
        $container = new ContainerBuilder();
        new PhilOwnershipTransferBundle()->build($container);

        self::assertCount(1, array_filter($container->getCompilerPassConfig()->getPasses(), static fn (object $pass): bool => $pass instanceof RequirementsPass));
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([]);
        $connection = new Reference('doctrine.dbal.default_connection');
        $transfers = new Reference(OwnershipTransfers::class);

        self::assertSame(DbalOwnershipTransferStore::class, (string) $container->getAlias(OwnershipTransferStoreInterface::class));
        self::assertTrue($container->getAlias(OwnershipTransferStoreInterface::class)->isPublic());
        self::assertEquals([$connection], $container->getDefinition(DbalOwnershipTransferStore::class)->getArguments());
        self::assertEquals([$connection], $container->getDefinition(OwnershipTransferSchemaListener::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'default']], $container->getDefinition(OwnershipTransferSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertFalse($container->hasAlias(OwnerRegistryInterface::class));
        self::assertSame([[], ['editor', 'viewer']], $container->getDefinition(NamedAdministrators::class)->getArguments());
        self::assertSame(NamedAdministrators::class, (string) $container->getAlias(TransferPolicyInterface::class));
        self::assertTrue($container->getAlias(TransferPolicyInterface::class)->isPublic());
        self::assertEquals([
            new Reference(OwnershipTransferStoreInterface::class),
            new Reference(OwnerRegistryInterface::class),
            new Reference('clock'),
            new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference(TransferPolicyInterface::class),
            'P7D',
            new Reference(TransactionInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ], $container->getDefinition(OwnershipTransfers::class)->getArguments());
        self::assertSame(DbalTransaction::class, (string) $container->getAlias(TransactionInterface::class));
        self::assertEquals([$connection], $container->getDefinition(DbalTransaction::class)->getArguments());
        self::assertTrue($container->getDefinition(OwnershipTransfers::class)->isPublic());
        self::assertEquals([$transfers], $container->getDefinition(ExpireOffersHandler::class)->getArguments());
        self::assertSame([['handles' => ExpireOffers::class]], $container->getDefinition(ExpireOffersHandler::class)->getTag('messenger.message_handler'));
        self::assertEquals([$transfers], $container->getDefinition(ExpireCommand::class)->getArguments());
        self::assertSame([['command' => 'phil:ownership-transfer:expire', 'description' => 'Ends the ownership offers whose time ran out']], $container->getDefinition(ExpireCommand::class)->getTag('console.command'));
        self::assertFalse($container->hasDefinition(OwnershipTransferSchedule::class));
        self::assertEquals([$transfers], $container->getDefinition(OwnershipTransferPrivacy::class)->getArguments());
        self::assertSame([[]], $container->getDefinition(OwnershipTransferPrivacy::class)->getTag('phil_privacy.exporter'));
        self::assertSame([[]], $container->getDefinition(OwnershipTransferPrivacy::class)->getTag('phil_privacy.eraser'));
        self::assertFalse($container->hasDefinition(OfferController::class), 'The pages need Twig.');
    }

    public function testTheMemoryStore(): void
    {
        $container = $this->load([['store' => 'memory']]);
        self::assertFalse($container->hasAlias(TransactionInterface::class));

        self::assertSame(InMemoryOwnershipTransferStore::class, (string) $container->getAlias(OwnershipTransferStoreInterface::class));
        self::assertTrue($container->getAlias(OwnershipTransferStoreInterface::class)->isPublic());
        self::assertTrue($container->hasDefinition(InMemoryOwnershipTransferStore::class));
        self::assertFalse($container->hasDefinition(DbalOwnershipTransferStore::class));
        self::assertFalse($container->hasDefinition(OwnershipTransferSchemaListener::class));
    }

    public function testTheConnectionTheOwnersThePolicyAndTheLifetime(): void
    {
        $container = $this->load([['connection' => 'archive', 'owners' => 'app.owners', 'policy' => 'app.policy', 'lifetime' => 'PT12H']]);
        $connection = new Reference('doctrine.dbal.archive_connection');

        self::assertEquals([$connection], $container->getDefinition(DbalOwnershipTransferStore::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'archive']], $container->getDefinition(OwnershipTransferSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertSame('app.owners', (string) $container->getAlias(OwnerRegistryInterface::class));
        self::assertTrue($container->getAlias(OwnerRegistryInterface::class)->isPublic());
        self::assertSame('app.policy', (string) $container->getAlias(TransferPolicyInterface::class));
        self::assertFalse($container->hasDefinition(NamedAdministrators::class));
        self::assertSame('PT12H', $container->getDefinition(OwnershipTransfers::class)->getArgument(5));
    }

    public function testTheAdministratorsAndTheKeptRoles(): void
    {
        $container = $this->load([['administrators' => ['admin-1', 'admin-é'], 'kept_roles' => ['co-owner', 'viewer']]]);

        self::assertSame([['admin-1', 'admin-é'], ['co-owner', 'viewer']], $container->getDefinition(NamedAdministrators::class)->getArguments());
    }

    public function testTheScheduleOfTheExpiry(): void
    {
        $container = $this->load([['expire' => ['schedule' => ['every' => '15 minutes', 'time' => '23:45']]]]);

        self::assertSame(['15 minutes', '23:45'], $container->getDefinition(OwnershipTransferSchedule::class)->getArguments());
        self::assertSame([['name' => 'phil_ownership_transfer']], $container->getDefinition(OwnershipTransferSchedule::class)->getTag('scheduler.schedule_provider'));
        self::assertSame(['1 hour', '00:00'], $this->load([['expire' => ['schedule' => true]]])->getDefinition(OwnershipTransferSchedule::class)->getArguments());
    }

    public function testTheTimesOfTheDayAreTaken(): void
    {
        self::assertSame(['1 day', '19:59'], $this->load([['expire' => ['schedule' => ['every' => '1 day', 'time' => '19:59']]]])->getDefinition(OwnershipTransferSchedule::class)->getArguments());
        self::assertSame(['1 hour', '09:05'], $this->load([['expire' => ['schedule' => ['time' => '09:05']]]])->getDefinition(OwnershipTransferSchedule::class)->getArguments());
    }

    public function testTheLongestAndShortestLifetimesAreTaken(): void
    {
        self::assertSame('PT1H', $this->load([['lifetime' => 'PT1H']])->getDefinition(OwnershipTransfers::class)->getArgument(5));
        self::assertSame('P30D', $this->load([['lifetime' => 'P30D']])->getDefinition(OwnershipTransfers::class)->getArgument(5));
    }

    public function testThePrivacyCanBeTurnedOff(): void
    {
        self::assertFalse($this->load([['privacy' => false]])->hasDefinition(OwnershipTransferPrivacy::class));
    }

    public function testThePagesWithTwig(): void
    {
        $container = $this->load([], self::TWIG);
        $shared = [new Reference(Access::class), new Reference(TransferGuard::class), new Reference(Pages::class), new Reference('router')];
        $transfers = new Reference(OwnershipTransfers::class);
        $members = new Reference(MemberDirectoryInterface::class);

        self::assertEquals([new Reference('security.token_storage')], $container->getDefinition(TokenMemberDirectory::class)->getArguments());
        self::assertSame(TokenMemberDirectory::class, (string) $container->getAlias(MemberDirectoryInterface::class));
        self::assertEquals([new Reference('security.csrf.token_manager')], $container->getDefinition(TransferGuard::class)->getArguments());
        self::assertEquals([new Reference('security.authorization_checker'), $members, 'IS_AUTHENTICATED_RECENTLY'], $container->getDefinition(Access::class)->getArguments());
        self::assertEquals([new Reference('twig'), '@PhilOwnershipTransfer/layout.html.twig'], $container->getDefinition(Pages::class)->getArguments());
        self::assertEquals([$transfers, ...$shared], $container->getDefinition(OfferController::class)->getArguments());
        self::assertTrue($container->getDefinition(OfferController::class)->isPublic());
        self::assertEquals([
            $transfers,
            new Reference(OwnerRegistryInterface::class),
            new Reference(TransferPolicyInterface::class),
            $members,
            ...$shared,
            ['editor', 'viewer'],
        ], $container->getDefinition(ResourceController::class)->getArguments());
        self::assertTrue($container->getDefinition(ResourceController::class)->isPublic());
    }

    public function testTheTwigExtensionAloneTurnsThePagesOn(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new class extends Extension {
            public function load(array $configs, ContainerBuilder $container): void
            {
            }

            public function getAlias(): string
            {
                return 'twig';
            }
        });
        $this->extension()->load([], $container);

        self::assertTrue($container->hasDefinition(OfferController::class));
    }

    public function testThePagesTheirOptions(): void
    {
        $container = $this->load([['members' => 'app.members', 'reauthentication' => 'IS_AUTHENTICATED_VERY_RECENTLY', 'layout' => 'base.html.twig', 'kept_roles' => ['viewer']]], self::TWIG);

        self::assertFalse($container->hasDefinition(TokenMemberDirectory::class));
        self::assertSame('app.members', (string) $container->getAlias(MemberDirectoryInterface::class));
        self::assertSame('IS_AUTHENTICATED_VERY_RECENTLY', $container->getDefinition(Access::class)->getArgument(2));
        self::assertSame('base.html.twig', $container->getDefinition(Pages::class)->getArgument(1));
        self::assertSame(['viewer'], $container->getDefinition(ResourceController::class)->getArgument(8));
    }

    public function testThePagesCanBeTurnedOff(): void
    {
        $container = $this->load([['pages' => false]], self::TWIG);

        self::assertFalse($container->hasDefinition(OfferController::class));
        self::assertFalse($container->hasDefinition(TransferGuard::class));
    }

    public function testThePagesNeedTwigAmongTheBundles(): void
    {
        self::assertFalse($this->load([], ['FrameworkBundle' => FrameworkBundle::class])->hasDefinition(OfferController::class));
    }

    public function testWithoutTheListOfBundlesThePagesWait(): void
    {
        $container = new ContainerBuilder();
        $this->extension()->load([], $container);

        self::assertFalse($container->hasDefinition(OfferController::class));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidConfigurations(): iterable
    {
        yield 'an unknown store' => [['store' => 'redis'], 'redis'];
        yield 'an administrator by email' => [['administrators' => ['ada@example.com']], 'An administrator is a member identifier'];
        yield 'an administrator that is not text' => [['administrators' => [12]], 'An administrator is a member identifier'];
        yield 'a role in capitals' => [['kept_roles' => ['Editor']], 'A role is 1 to 32 lowercase letters'];
        yield 'a role that is not text' => [['kept_roles' => [12]], 'A role is 1 to 32 lowercase letters'];
        yield 'a lifetime too short' => [['lifetime' => 'PT30M'], 'The lifetime of an offer is an ISO 8601 duration from "PT1H" to "P30D"'];
        yield 'a lifetime too long' => [['lifetime' => 'P31D'], 'The lifetime of an offer'];
        yield 'a lifetime that is no duration' => [['lifetime' => 'a week'], 'The lifetime of an offer'];
        yield 'a lifetime that is not text' => [['lifetime' => 7], 'The lifetime of an offer'];
        yield 'an unknown attribute' => [['reauthentication' => 'IS_AUTHENTICATED_FULLY'], 'IS_AUTHENTICATED_FULLY'];
        yield 'a period that is no time' => [['expire' => ['schedule' => ['every' => 'sometimes']]], 'The period is a positive relative time'];
        yield 'a period that goes back' => [['expire' => ['schedule' => ['every' => '-1 hour']]], 'The period is a positive relative time'];
        yield 'a period of nothing' => [['expire' => ['schedule' => ['every' => '0 hours']]], 'The period is a positive relative time'];
        yield 'a period that is not text' => [['expire' => ['schedule' => ['every' => 3600]]], 'The period is a positive relative time'];
        yield 'an hour past the day' => [['expire' => ['schedule' => ['time' => '24:00']]], 'The time is HH:MM, in UTC'];
        yield 'a time without minutes' => [['expire' => ['schedule' => ['time' => '4']]], 'The time is HH:MM, in UTC'];
        yield 'a time with more after it' => [['expire' => ['schedule' => ['time' => "04:00\n"]]], 'The time is HH:MM, in UTC'];
        yield 'a time that is not text' => [['expire' => ['schedule' => ['time' => 400]]], 'The time is HH:MM, in UTC'];
        yield 'an empty connection' => [['connection' => ''], 'connection'];
        yield 'an empty layout' => [['layout' => ''], 'layout'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('invalidConfigurations')]
    public function testAWrongValueStopsTheBuild(array $config, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->load([$config]);
    }

    /**
     * @param list<array<string, mixed>> $configs
     * @param array<string, string>      $bundles
     */
    private function load(array $configs, array $bundles = []): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', $bundles);
        $this->extension()->load($configs, $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilOwnershipTransferBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
