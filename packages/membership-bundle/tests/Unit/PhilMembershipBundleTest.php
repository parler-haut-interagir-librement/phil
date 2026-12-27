<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Tests\Unit;

use DateTimeZone;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Phil\CommerceSubscriptionBundle\Application\Contract\OrganizationMembership;
use Phil\CommerceSubscriptionBundle\Domain\Event\SubscriptionEnded;
use Phil\CommerceSubscriptionBundle\Domain\Event\SubscriptionRenewed;
use Phil\MembershipBundle\Application\Memberships;
use Phil\MembershipBundle\Application\RenewalReminders;
use Phil\MembershipBundle\Application\Standing;
use Phil\MembershipBundle\Domain\Contract\MembershipRepository;
use Phil\MembershipBundle\Domain\Exception\MembershipRefused;
use Phil\MembershipBundle\Domain\Level\LevelCatalog;
use Phil\MembershipBundle\Infrastructure\Commerce\AttachedOrganizations;
use Phil\MembershipBundle\Infrastructure\Commerce\SubscriptionMemberships;
use Phil\MembershipBundle\Infrastructure\Console\RemindRenewalsCommand;
use Phil\MembershipBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\MembershipBundle\Infrastructure\Doctrine\DoctrineMembershipRepository;
use Phil\MembershipBundle\Infrastructure\Http\CardController;
use Phil\MembershipBundle\Infrastructure\Privacy\MembershipPrivacy;
use Phil\MembershipBundle\PhilMembershipBundle;
use Phil\PrivacyBundle\PhilPrivacyBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilMembershipBundle::class)]
final class PhilMembershipBundleTest extends TestCase
{
    private const array WITH_DOCTRINE = ['DoctrineBundle' => DoctrineBundle::class];

    public function testTheAlias(): void
    {
        self::assertSame('phil_membership', $this->extension()->getAlias());
    }

    public function testWithoutDoctrineNothingIsRegistered(): void
    {
        $container = $this->load([], []);

        self::assertFalse($container->hasDefinition(Memberships::class));
        self::assertFalse($container->hasDefinition(LevelCatalog::class));
    }

    public function testWithDoctrineTheServicesAreRegistered(): void
    {
        $container = $this->load([['levels' => ['family' => ['term' => 'fixed', 'offers' => ['family-yearly']]], 'default_quotas' => ['guests' => 1], 'reminders' => ['days_before' => 14, 'batch' => 50], 'timezone' => 'America/Toronto']]);

        foreach ([LevelCatalog::class, Memberships::class, Standing::class, RenewalReminders::class, CardController::class] as $public) {
            self::assertTrue($container->getDefinition($public)->isPublic(), $public);
        }

        self::assertSame(DoctrineMembershipRepository::class, (string) $container->getAlias(MembershipRepository::class));
        self::assertTrue($container->getAlias(MembershipRepository::class)->isPublic());
        self::assertSame(['doctrine.event_listener' => [['event' => 'loadClassMetadata']]], $container->getDefinition(BinaryKeysListener::class)->getTags());
        self::assertEquals(new Reference('doctrine.orm.entity_manager'), $container->getDefinition(DoctrineMembershipRepository::class)->getArgument(0));
        self::assertSame('family', array_key_first($this->argument($container, LevelCatalog::class, 0)));

        $timezone = $container->getDefinition(Memberships::class)->getArgument(2);
        self::assertInstanceOf(Definition::class, $timezone);
        self::assertSame([DateTimeZone::class, ['America/Toronto']], [$timezone->getClass(), $timezone->getArguments()]);
        self::assertSame(['guests' => 1], $container->getDefinition(Standing::class)->getArgument(2));
        self::assertSame([14, 50], \array_slice($container->getDefinition(RenewalReminders::class)->getArguments(), 2));
        self::assertTrue($container->getDefinition(CardController::class)->hasTag('controller.service_arguments'));
        self::assertTrue($container->getDefinition(RemindRenewalsCommand::class)->hasTag('console.command'));
        self::assertSame(
            [['event' => SubscriptionRenewed::class, 'method' => 'onRenewed'], ['event' => SubscriptionEnded::class, 'method' => 'onEnded']],
            $container->getDefinition(SubscriptionMemberships::class)->getTag('kernel.event_listener'),
        );
        self::assertFalse($container->hasAlias(OrganizationMembership::class));
        self::assertFalse($container->hasDefinition(MembershipPrivacy::class));
        self::assertEquals([new Reference(Standing::class), new Reference('clock')], $container->getDefinition(CardController::class)->getArguments());
        self::assertEquals([new Reference(Memberships::class), new Reference(LevelCatalog::class)], $container->getDefinition(SubscriptionMemberships::class)->getArguments());
        self::assertEquals([new Reference(RenewalReminders::class), new Reference('clock'), new Reference('doctrine.orm.entity_manager')], $container->getDefinition(RemindRenewalsCommand::class)->getArguments());
    }

    public function testALevelsDefaults(): void
    {
        $level = $this->argument($this->load([['levels' => ['a' => []]]]), LevelCatalog::class, 0)['a'];

        self::assertIsArray($level);
        self::assertSame(['anniversary', 12, '01-01', 0, null, true, false, 0], [$level['term'], $level['months'], $level['anchor'], $level['grace_days'], $level['uses'], $level['parallel_use'], $level['transferable'], $level['attached_members']]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function boundaries(): iterable
    {
        yield 'an anniversary term' => [['levels' => ['a' => ['term' => 'anniversary']]]];
        yield 'no grace' => [['levels' => ['a' => ['grace_days' => 0]]]];
        yield 'a grace of a leap year' => [['levels' => ['a' => ['grace_days' => 366]]]];
        yield 'a single use' => [['levels' => ['a' => ['uses' => 1]]]];
        yield 'no attached members' => [['levels' => ['a' => ['attached_members' => 0]]]];
        yield 'a quota of none' => [['levels' => ['a' => ['quotas' => ['guests' => 0]]]]];
        yield 'a default quota of none' => [['default_quotas' => ['guests' => 0]]];
        yield 'a reminder the day before' => [['reminders' => ['days_before' => 1]]];
        yield 'a reminder a leap year before' => [['reminders' => ['days_before' => 366]]];
        yield 'one reminder a run' => [['reminders' => ['batch' => 1]]];
        yield 'ten thousand reminders a run' => [['reminders' => ['batch' => 10000]]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('boundaries')]
    public function testTheBoundariesAreAccepted(array $config): void
    {
        self::assertTrue($this->load([$config])->hasDefinition(Memberships::class));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function beyondTheBoundaries(): iterable
    {
        yield 'a negative grace' => [['levels' => ['a' => ['grace_days' => -1]]]];
        yield 'a grace beyond a leap year' => [['levels' => ['a' => ['grace_days' => 367]]]];
        yield 'no use' => [['levels' => ['a' => ['uses' => 0]]]];
        yield 'negative attached members' => [['levels' => ['a' => ['attached_members' => -1]]]];
        yield 'a negative quota' => [['levels' => ['a' => ['quotas' => ['guests' => -1]]]]];
        yield 'a negative default quota' => [['default_quotas' => ['guests' => -1]]];
        yield 'a reminder on the day' => [['reminders' => ['days_before' => 0]]];
        yield 'a reminder beyond a leap year' => [['reminders' => ['days_before' => 367]]];
        yield 'no reminder a run' => [['reminders' => ['batch' => 0]]];
        yield 'beyond ten thousand reminders a run' => [['reminders' => ['batch' => 10001]]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('beyondTheBoundaries')]
    public function testBeyondTheBoundariesTheConfigurationIsRefused(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([$config]);
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([]);
        $timezone = $container->getDefinition(Memberships::class)->getArgument(2);

        self::assertInstanceOf(Definition::class, $timezone);
        self::assertSame([date_default_timezone_get()], $timezone->getArguments());
        self::assertSame([30, 500], \array_slice($container->getDefinition(RenewalReminders::class)->getArguments(), 2));
        self::assertSame([], $container->getDefinition(Standing::class)->getArgument(2));
        self::assertSame([], $this->argument($container, LevelCatalog::class, 0));
    }

    public function testTheMembershipsMayBeTheOrganizationsOfSubscriptions(): void
    {
        $container = $this->load([['organizations' => true]]);

        self::assertSame(AttachedOrganizations::class, (string) $container->getAlias(OrganizationMembership::class));
        self::assertTrue($container->getAlias(OrganizationMembership::class)->isPublic());
        self::assertEquals([new Reference(MembershipRepository::class), new Reference('clock')], $container->getDefinition(AttachedOrganizations::class)->getArguments());
    }

    public function testWithThePrivacyBundleTheMembershipsAreExported(): void
    {
        $container = $this->load([], [...self::WITH_DOCTRINE, 'PhilPrivacyBundle' => PhilPrivacyBundle::class]);

        self::assertTrue($container->getDefinition(MembershipPrivacy::class)->hasTag('phil_privacy.exporter'));
        self::assertEquals([new Reference(MembershipRepository::class)], $container->getDefinition(MembershipPrivacy::class)->getArguments());
    }

    public function testAWrongLevelFailsWhenTheContainerIsBuilt(): void
    {
        $this->expectException(MembershipRefused::class);
        $this->expectExceptionMessageIsOrContains('a fixed period lasts 1, 2, 3, 4, 6 or 12 months');

        $this->load([['levels' => ['family' => ['term' => 'fixed', 'months' => 5]]]], []);
    }

    public function testAnUnknownTimeZoneIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('is not a time zone identifier, as "America/Toronto".');

        $this->load([['timezone' => 'Mars/Olympus']]);
    }

    public function testDoctrineMapsTheDomainModels(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', self::WITH_DOCTRINE);
        $container->registerExtension($this->doctrine());

        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);

        /** @var list<array{orm: array{mappings: array<string, array{type: string, is_bundle: bool, dir: string, prefix: string}>}}> $config */
        $config = $container->getExtensionConfig('doctrine');
        $mapping = $config[0]['orm']['mappings']['PhilMembershipBundle'];

        self::assertSame(['attribute', false], [$mapping['type'], $mapping['is_bundle']]);
        self::assertSame('Phil\MembershipBundle\Domain\Model', $mapping['prefix']);
        self::assertDirectoryExists($mapping['dir']);
        self::assertStringEndsWith('/src/Domain/Model', $mapping['dir']);
    }

    public function testWithoutDoctrineNothingIsMapped(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', []);
        $container->registerExtension($this->doctrine());

        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);

        self::assertSame([], $container->getExtensionConfig('doctrine'));
    }

    /**
     * @param list<array<string, mixed>> $configs
     * @param array<string, string>      $bundles
     */
    private function load(array $configs, array $bundles = self::WITH_DOCTRINE): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', $bundles);
        $this->extension()->load($configs, $container);

        return $container;
    }

    /**
     * @return array<mixed>
     */
    private function argument(ContainerBuilder $container, string $service, int $index): array
    {
        $argument = $container->getDefinition($service)->getArgument($index);
        self::assertIsArray($argument);

        return $argument;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilMembershipBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }

    private function doctrine(): ExtensionInterface
    {
        return new class implements ExtensionInterface {
            public function load(array $configs, ContainerBuilder $container): void
            {
            }

            public function getNamespace(): string
            {
                return '';
            }

            public function getXsdValidationBasePath(): false
            {
                return false;
            }

            public function getAlias(): string
            {
                return 'doctrine';
            }
        };
    }
}
