<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Unit\Infrastructure\DependencyInjection;

use LogicException;
use Phil\PrivacyBundle\Application\Contract\AnonymizationRegister;
use Phil\PrivacyBundle\Application\Handler\RemindAnonymizationReassessmentsHandler;
use Phil\PrivacyBundle\Application\Message\RemindAnonymizationReassessments;
use Phil\PrivacyBundle\Infrastructure\Console\AnonymizationCommand;
use Phil\PrivacyBundle\Infrastructure\Console\AnonymizationsCommand;
use Phil\PrivacyBundle\Infrastructure\Database\DbalAnonymizationRegister;
use Phil\PrivacyBundle\Infrastructure\Database\PrivacyTables;
use Phil\PrivacyBundle\Infrastructure\DependencyInjection\AnonymizationRegisterServices;
use Phil\PrivacyBundle\Infrastructure\DependencyInjection\PrivacyServicesPass;
use Phil\PrivacyBundle\Infrastructure\DependencyInjection\RightsConfiguration;
use Phil\PrivacyBundle\Infrastructure\DependencyInjection\RightsServices;
use Phil\PrivacyBundle\Infrastructure\Scheduler\PrivacySchedule;
use Phil\PrivacyBundle\PhilPrivacyBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(RightsConfiguration::class)]
#[CoversClass(RightsServices::class)]
#[CoversClass(AnonymizationRegisterServices::class)]
#[CoversClass(PrivacyServicesPass::class)]
final class AnonymizationRegisterWiringTest extends TestCase
{
    public function testOffByDefaultNothingIsKept(): void
    {
        $container = $this->load([]);

        self::assertFalse($container->hasAlias(AnonymizationRegister::class));
        self::assertFalse($container->hasDefinition(DbalAnonymizationRegister::class));
        self::assertFalse($container->hasDefinition(AnonymizationCommand::class));
        self::assertFalse($container->hasDefinition(RemindAnonymizationReassessmentsHandler::class));
        self::assertFalse($container->hasDefinition(PrivacySchedule::class));
    }

    public function testTurnedOnTheRegisterItsCommandsAndItsReminderAreWired(): void
    {
        $container = $this->load(['anonymization_register' => ['enabled' => true, 'reassess_every' => 'P6M', 'reminder_frequency' => '1 week']]);

        self::assertSame(DbalAnonymizationRegister::class, (string) $container->getAlias(AnonymizationRegister::class));
        self::assertTrue($container->getAlias(AnonymizationRegister::class)->isPublic());
        self::assertEquals(new Reference('database_connection'), $container->getDefinition(DbalAnonymizationRegister::class)->getArgument(0));
        self::assertEquals([new Reference(AnonymizationRegister::class), new Reference('clock'), 'P6M'], $container->getDefinition(AnonymizationCommand::class)->getArguments());
        self::assertTrue($container->getDefinition(AnonymizationCommand::class)->hasTag('console.command'));
        self::assertEquals([new Reference(AnonymizationRegister::class), new Reference('clock')], $container->getDefinition(AnonymizationsCommand::class)->getArguments());
        self::assertTrue($container->getDefinition(AnonymizationsCommand::class)->hasTag('console.command'));

        $handler = $container->getDefinition(RemindAnonymizationReassessmentsHandler::class);
        self::assertEquals([new Reference(AnonymizationRegister::class), new Reference('clock'), new Reference('logger')], $handler->getArguments());
        self::assertSame([['handles' => RemindAnonymizationReassessments::class]], $handler->getTag('messenger.message_handler'));
        self::assertSame('1 week', $container->getDefinition(PrivacySchedule::class)->getArgument(2));
    }

    public function testTheReminderAloneMakesTheSchedule(): void
    {
        $container = $this->load(['anonymization_register' => ['enabled' => true], 'account_deletion' => ['enabled' => false]]);

        self::assertSame([null, null, '1 day'], $container->getDefinition(PrivacySchedule::class)->getArguments());
        self::assertSame('P1Y', $container->getDefinition(AnonymizationCommand::class)->getArgument(2));
    }

    public function testAStoreOfTheApplicationCanBeNamed(): void
    {
        $container = $this->load(['anonymization_register' => ['enabled' => true, 'store' => 'app.anonymizations']]);

        self::assertSame('app.anonymizations', (string) $container->getAlias(AnonymizationRegister::class));
    }

    public function testABadPeriodStopsTheBuild(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('phil_privacy.anonymization_register.reassess_every: ');

        $this->load(['anonymization_register' => ['enabled' => true, 'reassess_every' => 'yearly']]);
    }

    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function missingParts(): iterable
    {
        yield 'database' => [['clock', 'logger'], 'needs an AnonymizationRegister: Doctrine DBAL for the table of the bundle, or anonymization_register.store'];
        yield 'clock' => [['database_connection', 'logger'], 'needs the clock component (symfony/clock)'];
    }

    /**
     * @param list<string> $present
     */
    #[DataProvider('missingParts')]
    public function testTurnedOnItNeedsAStoreAndAClock(array $present, string $message): void
    {
        $container = $this->load(['anonymization_register' => ['enabled' => true]]);

        foreach ($present as $id) {
            $container->register($id, stdClass::class);
        }

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('phil_privacy.anonymization_register is enabled and '.$message.'.');

        new PrivacyServicesPass()->process($container);
    }

    public function testWithItsPartsTheRegisterKeepsItsTable(): void
    {
        $container = $this->load(['anonymization_register' => ['enabled' => true]]);

        foreach (['database_connection', 'clock', 'logger', 'messenger.default_bus'] as $id) {
            $container->register($id, stdClass::class);
        }

        new PrivacyServicesPass()->process($container);

        self::assertTrue($container->hasDefinition(DbalAnonymizationRegister::class));
        self::assertTrue($container->hasDefinition(RemindAnonymizationReassessmentsHandler::class));
        self::assertContains(PrivacyTables::ANONYMIZATIONS, (array) $container->getParameter(PrivacyServicesPass::TABLES_PARAMETER));
        self::assertSame('1 day', $container->getDefinition(PrivacySchedule::class)->getArgument(2));
    }

    public function testAStoreOfTheApplicationAddsNoTable(): void
    {
        $container = $this->load(['anonymization_register' => ['enabled' => true, 'store' => 'app.anonymizations']]);

        foreach (['database_connection', 'clock', 'logger', 'app.anonymizations'] as $id) {
            $container->register($id, stdClass::class);
        }

        new PrivacyServicesPass()->process($container);

        self::assertFalse($container->hasDefinition(DbalAnonymizationRegister::class));
        self::assertNotContains(PrivacyTables::ANONYMIZATIONS, (array) $container->getParameter(PrivacyServicesPass::TABLES_PARAMETER));
    }

    public function testWithoutALoggerTheReminderLeavesTheSchedule(): void
    {
        $container = $this->load(['anonymization_register' => ['enabled' => true], 'account_deletion' => ['enabled' => false], 'retention' => ['rules' => ['logs' => ['store' => 'app_log', 'period' => 'P30D']]]]);

        foreach (['database_connection', 'clock', 'lock.factory', 'messenger.default_bus'] as $id) {
            $container->register($id, stdClass::class);
        }

        new PrivacyServicesPass()->process($container);

        self::assertFalse($container->hasDefinition(RemindAnonymizationReassessmentsHandler::class));
        self::assertTrue($container->hasDefinition(AnonymizationsCommand::class));
        self::assertTrue($container->hasDefinition(DbalAnonymizationRegister::class));
        self::assertSame([null, '1 day', null], $container->getDefinition(PrivacySchedule::class)->getArguments());
    }

    public function testWithoutALoggerAndAnythingElseToScheduleTheScheduleGoesAway(): void
    {
        $container = $this->load(['anonymization_register' => ['enabled' => true], 'account_deletion' => ['enabled' => false]]);

        foreach (['database_connection', 'clock', 'messenger.default_bus'] as $id) {
            $container->register($id, stdClass::class);
        }

        new PrivacyServicesPass()->process($container);

        self::assertFalse($container->hasDefinition(PrivacySchedule::class));
    }

    /**
     * @param array<string, mixed> $config
     */
    private function load(array $config): ContainerBuilder
    {
        $bundle = new PhilPrivacyBundle('php://memory');
        $container = new ContainerBuilder();
        $instanceof = [];
        $extension = $bundle->getContainerExtension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);
        $configuration = $extension->getConfiguration([], $container);
        self::assertInstanceOf(ConfigurationInterface::class, $configuration);
        $bundle->loadExtension(new Processor()->processConfiguration($configuration, [$config]), new ContainerConfigurator($container, new PhpFileLoader($container, new FileLocator()), $instanceof, __FILE__, __FILE__), $container);

        return $container;
    }
}
