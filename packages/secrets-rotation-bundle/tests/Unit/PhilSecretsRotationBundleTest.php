<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Tests\Unit;

use Phil\SecretsRotation\Contract\KeyRingStoreInterface;
use Phil\SecretsRotation\Inventory;
use Phil\SecretsRotation\Rotator;
use Phil\SecretsRotationBundle\Application\AdvanceSecrets;
use Phil\SecretsRotationBundle\Application\KeyRings;
use Phil\SecretsRotationBundle\Application\SecretsAdvancer;
use Phil\SecretsRotationBundle\Infrastructure\Console\AdvanceCommand;
use Phil\SecretsRotationBundle\Infrastructure\Console\CompromiseCommand;
use Phil\SecretsRotationBundle\Infrastructure\Console\RotateCommand;
use Phil\SecretsRotationBundle\Infrastructure\Console\StatusCommand;
use Phil\SecretsRotationBundle\Infrastructure\DependencyInjection\InventoryFactory;
use Phil\SecretsRotationBundle\Infrastructure\Scheduler\SecretsRotationSchedule;
use Phil\SecretsRotationBundle\Infrastructure\Store\KeyRingDirectory;
use Phil\SecretsRotationBundle\PhilSecretsRotationBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Argument\ServiceLocatorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Scheduler\SchedulerBundle;

#[CoversClass(PhilSecretsRotationBundle::class)]
final class PhilSecretsRotationBundleTest extends TestCase
{
    public function testTheServicesFollowTheConfiguration(): void
    {
        $container = $this->load([[
            'directory' => '/srv/rings',
            'secrets' => [
                'remember-me' => ['retirement' => 'after', 'retirement_window' => 'P90D', 'max_age' => 'P30D', 'propagation' => 'PT10M', 'impact' => 'Cookies older than 90 days', 'testers' => ['app.tester']],
                'totp.seeds' => ['retirement' => 'after_rewrap', 'rewrap' => 'app.rewrap', 'generator' => 'text', 'length' => 43, 'placement' => true],
                'lookups' => ['retirement' => 'forever', 'generator' => 'bytes'],
            ],
        ]]);

        self::assertEqualsCanonicalizing(['service_container', KeyRingStoreInterface::class, Inventory::class, Rotator::class, KeyRings::class, SecretsAdvancer::class, AdvanceCommand::class, RotateCommand::class, CompromiseCommand::class, StatusCommand::class, SecretsRotationSchedule::class], array_keys($container->getDefinitions()));
        self::assertSame([KeyRingDirectory::class, 'open'], $container->getDefinition(KeyRingStoreInterface::class)->getFactory());
        self::assertSame(['/srv/rings'], $container->getDefinition(KeyRingStoreInterface::class)->getArguments());

        $inventory = $container->getDefinition(Inventory::class);
        self::assertSame([InventoryFactory::class, 'create'], $inventory->getFactory());
        $secrets = $inventory->getArgument(0);
        self::assertIsArray($secrets);
        self::assertSame(['remember-me', 'totp.seeds', 'lookups'], array_keys($secrets));
        self::assertSame(
            ['retirement' => 'after_rewrap', 'rewrap' => 'app.rewrap', 'generator' => 'text', 'length' => 43, 'placement' => true, 'retirement_window' => null, 'max_age' => null, 'propagation' => null, 'impact' => '', 'testers' => []],
            $secrets['totp.seeds'],
        );
        $locator = $inventory->getArgument(1);
        self::assertInstanceOf(ServiceLocatorArgument::class, $locator);
        self::assertEquals(['app.tester' => new Reference('app.tester'), 'app.rewrap' => new Reference('app.rewrap')], $locator->getValues());

        self::assertEquals([new Reference(Inventory::class), new Reference(KeyRingStoreInterface::class), new Reference('clock'), new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE)], $container->getDefinition(Rotator::class)->getArguments());
        self::assertEquals([new Reference(Rotator::class)], $container->getDefinition(KeyRings::class)->getArguments());
        self::assertTrue($container->getDefinition(KeyRings::class)->isPublic());

        $advancer = $container->getDefinition(SecretsAdvancer::class);
        self::assertEquals([new Reference(Rotator::class), new Reference(Inventory::class), new Reference('logger', ContainerInterface::IGNORE_ON_INVALID_REFERENCE)], $advancer->getArguments());
        self::assertSame([['channel' => 'secrets_rotation']], $advancer->getTag('monolog.logger'));
        self::assertSame([['handles' => AdvanceSecrets::class]], $advancer->getTag('messenger.message_handler'));
        self::assertSame([['name' => 'phil_secrets_rotation']], $container->getDefinition(SecretsRotationSchedule::class)->getTag('scheduler.schedule_provider'));

        self::assertEquals([new Reference(SecretsAdvancer::class)], $container->getDefinition(AdvanceCommand::class)->getArguments());

        foreach ([AdvanceCommand::class, RotateCommand::class, CompromiseCommand::class, StatusCommand::class] as $command) {
            self::assertTrue($container->getDefinition($command)->hasTag('console.command'));
        }

        self::assertEquals([new Reference(Rotator::class)], $container->getDefinition(RotateCommand::class)->getArguments());

        foreach ([CompromiseCommand::class, StatusCommand::class] as $command) {
            self::assertEquals([new Reference(Rotator::class), new Reference(Inventory::class)], $container->getDefinition($command)->getArguments());
        }
    }

    public function testTheDefaultsKeepTheRingsUnderVarAndAdvanceDaily(): void
    {
        $container = $this->load([]);

        self::assertSame(['%kernel.project_dir%/var/secrets-rotation'], $container->getDefinition(KeyRingStoreInterface::class)->getArguments());
        self::assertSame([], $container->getDefinition(Inventory::class)->getArgument(0));
        self::assertTrue($container->hasDefinition(SecretsRotationSchedule::class));
    }

    public function testAStoreOfTheApplicationAndNoSchedule(): void
    {
        $container = $this->load([['store' => 'app.vault_store', 'schedule' => false]]);

        self::assertFalse($container->hasDefinition(KeyRingStoreInterface::class));
        self::assertSame('app.vault_store', (string) $container->getAlias(KeyRingStoreInterface::class));
        self::assertFalse($container->hasDefinition(SecretsRotationSchedule::class));
        self::assertFalse($container->getDefinition(SecretsAdvancer::class)->hasTag('messenger.message_handler'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function refusedConfigurations(): iterable
    {
        yield 'a name with capitals' => [['secrets' => ['Remember' => ['retirement' => 'forever']]], 'A secret name is 1 to 64 lower-case letters'];
        yield 'a name of 65 characters' => [['secrets' => [str_repeat('a', 65) => ['retirement' => 'forever']]], 'A secret name is 1 to 64 lower-case letters'];
        yield 'no retirement' => [['secrets' => ['cookies' => []]], 'The child config "retirement" under "phil_secrets_rotation.secrets.cookies" must be configured'];
        yield 'an unknown retirement' => [['secrets' => ['cookies' => ['retirement' => 'later']]], 'The value "later" is not allowed for path "phil_secrets_rotation.secrets.cookies.retirement"'];
        yield 'a window missing' => [['secrets' => ['cookies' => ['retirement' => 'after']]], 'A secret retired after a window gives its retirement_window'];
        yield 'a rewrap missing' => [['secrets' => ['seeds' => ['retirement' => 'after_rewrap']]], 'A secret retired after a rewrap names its rewrap service'];
        yield 'a malformed duration' => [['secrets' => ['cookies' => ['retirement' => 'forever', 'max_age' => '90 days']]], 'A duration is an ISO 8601 duration, such as "P90D" or "PT10M": "90 days".'];
        yield 'a duration that is not text' => [['secrets' => ['cookies' => ['retirement' => 'forever', 'propagation' => 10]]], 'A duration is an ISO 8601 duration, such as "P90D" or "PT10M": 10.'];
        yield 'an unknown generator' => [['secrets' => ['cookies' => ['retirement' => 'forever', 'generator' => 'uuid']]], 'The value "uuid" is not allowed'];
        yield 'an empty directory' => [['directory' => ''], 'The path "phil_secrets_rotation.directory" cannot contain an empty value'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('refusedConfigurations')]
    public function testAConfigurationOutOfItsBoundsIsRefused(array $config, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->load([$config]);
    }

    public function testAnApplicationDurationsAndNamesAreAccepted(): void
    {
        $container = $this->load([['secrets' => ['a' => ['retirement' => 'after', 'retirement_window' => 'P1Y2M3DT4H'], '0.key_v-2' => ['retirement' => 'forever', 'propagation' => 'PT0S']]]]);

        $secrets = $container->getDefinition(Inventory::class)->getArgument(0);
        self::assertIsArray($secrets);
        self::assertSame(['a', '0.key_v-2'], array_keys($secrets));
    }

    public function testTheScheduleIsStatefulWhenTheSchedulerIsThere(): void
    {
        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $container = new ContainerBuilder();
        $container->registerExtension($extension);

        $extension->prepend($container);

        self::assertSame([], $container->getExtensionConfig('scheduler'));

        $scheduler = new SchedulerBundle()->getContainerExtension();
        self::assertNotNull($scheduler);
        $container = new ContainerBuilder();
        $container->registerExtension($scheduler);
        $container->registerExtension($extension);

        $extension->prepend($container);

        self::assertSame([['schedules' => ['phil_secrets_rotation' => ['stateful' => true, 'process_only_last_missed_run' => true]]]], $container->getExtensionConfig('scheduler'));
    }

    /**
     * @param list<array<string, mixed>> $configs
     */
    private function load(array $configs): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $this->extension()->load($configs, $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilSecretsRotationBundle()->getContainerExtension();
        self::assertNotNull($extension);

        return $extension;
    }
}
