<?php

declare(strict_types=1);

namespace Phil\LegalNoticesBundle\Tests\Unit;

use Phil\BackupBundle\PhilBackupBundle;
use Phil\LegalNotices\BackupRotation;
use Phil\LegalNotices\ChainedRetentionDurations;
use Phil\LegalNotices\Contract\RetentionDurations;
use Phil\LegalNotices\Exception\InvalidLegalNotice;
use Phil\LegalNotices\RetentionDuration;
use Phil\LegalNotices\RetentionKind;
use Phil\LegalNoticesBundle\Infrastructure\Backup\BackupRetentionDurations;
use Phil\LegalNoticesBundle\Infrastructure\DependencyInjection\BackupRetentionPass;
use Phil\LegalNoticesBundle\Infrastructure\DependencyInjection\LegalNoticesServices;
use Phil\LegalNoticesBundle\Infrastructure\Privacy\ScheduleRetentionDurations;
use Phil\LegalNoticesBundle\PhilLegalNoticesBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(BackupRetentionPass::class)]
#[CoversClass(BackupRetentionDurations::class)]
#[CoversClass(LegalNoticesServices::class)]
#[CoversClass(PhilLegalNoticesBundle::class)]
final class BackupRetentionPassTest extends TestCase
{
    public function testTheRotationOfTheBackupBundleIsTheRetentionOfTheBackups(): void
    {
        $container = $this->load([]);
        $this->backupBundle($container, [3, 7, 4, 12]);

        new BackupRetentionPass()->process($container);

        self::assertSame(BackupRetentionDurations::class, (string) $container->getAlias(RetentionDurations::class));
        self::assertFalse($container->hasParameter(BackupRetentionPass::REQUIRED));
        $durations = $this->durations($container);
        self::assertCount(1, $durations);
        self::assertSame('backups', $durations[0]->id);
        self::assertSame(RetentionKind::Fixed, $durations[0]->kind);
        self::assertSame('P12M', $durations[0]->duration);
        self::assertSame(LegalNoticesServices::BACKUP_LABELS['en'], $durations[0]->label('en'));
        self::assertSame(LegalNoticesServices::BACKUP_LABELS['fr'], $durations[0]->label('fr_CA'));
    }

    /**
     * The rotation is read by the class names and the order of the arguments of phil/backup-bundle: its own extension
     * proves that they still match.
     */
    public function testTheRotationIsReadFromTheBackupBundleItself(): void
    {
        $container = $this->load([]);
        $backup = new PhilBackupBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $backup);
        $backup->load([['allow_unencrypted' => true, 'rotation' => ['last' => 3, 'daily' => 40, 'weekly' => 4, 'monthly' => 1]]], $container);

        new BackupRetentionPass()->process($container);

        self::assertSame('P40D', $this->durations($container)[0]->duration);
    }

    public function testTheCountsMayBeParameters(): void
    {
        $container = $this->load(['retention' => ['backups' => ['interval' => 'P1W']]]);
        $container->setParameter('app.daily', 7);
        $this->backupBundle($container, ['%app.daily%', 0, 0, 0]);

        new BackupRetentionPass()->process($container);

        self::assertSame('P7W', $this->durations($container)[0]->duration);
    }

    public function testEachCountIsReadInItsPlace(): void
    {
        $container = $this->load([]);
        $this->backupBundle($container, [0, 0, 52, 1]);

        new BackupRetentionPass()->process($container);

        self::assertSame('P52W', $this->durations($container)[0]->duration);
    }

    public function testTheCountsLeftOutOfTheRotationKeepNothing(): void
    {
        $container = $this->load([]);
        $this->backupBundle($container, [2]);

        new BackupRetentionPass()->process($container);

        self::assertSame('P2D', $this->durations($container)[0]->duration);
    }

    public function testTheLabelsKeepTheirLocalesAsWritten(): void
    {
        $container = $this->load(['retention' => ['backups' => ['labels' => ['pt-BR' => 'Cópias']]]]);

        $labels = $container->getDefinition(BackupRetentionDurations::class)->getArgument(3);
        self::assertIsArray($labels);
        self::assertSame('Cópias', $labels['pt-BR'] ?? null);
    }

    public function testCountsThatAreNotIntegersFailTheBuild(): void
    {
        $container = $this->load([]);
        $this->backupBundle($container, ['seven', 0, 0, 0]);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('phil_legal_notices.retention.backups cannot read the rotation of phil/backup-bundle: its counts are not integers.');

        new BackupRetentionPass()->process($container);
    }

    public function testBackupsWithoutRotationAreKeptWithNoSetEnd(): void
    {
        $container = $this->load([]);
        $container->register(BackupRetentionPass::BACKUPS, stdClass::class);

        new BackupRetentionPass()->process($container);

        $durations = $this->durations($container);
        self::assertSame(RetentionKind::Indefinite, $durations[0]->kind);
        self::assertNull($durations[0]->duration);
    }

    public function testTheBackupsAreListedAfterTheScheduleOfTheSite(): void
    {
        $container = $this->load(['retention' => ['source' => 'app.schedule', 'backups' => ['id' => 'copies', 'labels' => ['en' => 'Copies', 'fr' => 'Copies de sûreté']]]]);
        $this->backupBundle($container, [0, 30, 0, 0]);

        new BackupRetentionPass()->process($container);

        self::assertSame(ChainedRetentionDurations::class, (string) $container->getAlias(RetentionDurations::class));
        self::assertEquals([[new Reference(ScheduleRetentionDurations::class), new Reference(BackupRetentionDurations::class)]], $container->getDefinition(ChainedRetentionDurations::class)->getArguments());
        self::assertEquals([new Definition(BackupRotation::class, [0, 30, 0, 0, 'P1D']), 'copies', 'Copies', ['en' => 'Copies', 'fr' => 'Copies de sûreté']], $container->getDefinition(BackupRetentionDurations::class)->getArguments());
    }

    public function testAServiceOfTheApplicationNamedAfterTheContractIsKeptBeforeTheBackups(): void
    {
        $container = $this->load([]);
        $this->backupBundle($container, [0, 30, 0, 0]);
        $mine = $container->register(RetentionDurations::class, stdClass::class);

        new BackupRetentionPass()->process($container);

        self::assertSame(ChainedRetentionDurations::class, (string) $container->getAlias(RetentionDurations::class));
        self::assertSame($mine, $container->getDefinition('.phil_legal_notices.retention.inner'));
        self::assertEquals([[new Reference('.phil_legal_notices.retention.inner'), new Reference(BackupRetentionDurations::class)]], $container->getDefinition(ChainedRetentionDurations::class)->getArguments());
    }

    public function testWithoutTheBackupBundleTheLineIsRemoved(): void
    {
        $container = $this->load([]);

        new BackupRetentionPass()->process($container);

        self::assertFalse($container->hasDefinition(BackupRetentionDurations::class));
        self::assertFalse($container->has(RetentionDurations::class));
        self::assertFalse($container->hasParameter(BackupRetentionPass::REQUIRED));
    }

    public function testTurnedOnWithoutTheBackupBundleFailsTheBuild(): void
    {
        $container = $this->load(['retention' => ['backups' => ['enabled' => true]]]);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('phil_legal_notices.retention.backups.enabled needs phil/backup-bundle, whose rotation it reads.');

        new BackupRetentionPass()->process($container);
    }

    public function testTurnedOffNothingIsRegistered(): void
    {
        $container = $this->load(['retention' => ['backups' => ['enabled' => false]]]);
        $this->backupBundle($container, [3, 0, 0, 0]);

        new BackupRetentionPass()->process($container);

        self::assertFalse($container->hasDefinition(BackupRetentionDurations::class));
        self::assertFalse($container->has(RetentionDurations::class));
    }

    public function testARotationWhosePeriodCannotBeWrittenFailsTheBuild(): void
    {
        $container = $this->load([]);
        $this->backupBundle($container, [10000, 0, 0, 0]);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('phil_legal_notices.retention.backups: "P10000D" is not an ISO 8601 duration');

        try {
            new BackupRetentionPass()->process($container);
        } catch (InvalidConfigurationException $invalidConfigurationException) {
            self::assertSame(0, $invalidConfigurationException->getCode());
            self::assertInstanceOf(InvalidLegalNotice::class, $invalidConfigurationException->getPrevious());

            throw $invalidConfigurationException;
        }
    }

    public function testABadLabelFailsTheBuild(): void
    {
        $container = $this->load(['retention' => ['backups' => ['labels' => ['en' => '']]]]);
        $this->backupBundle($container, [3, 0, 0, 0]);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('phil_legal_notices.retention.backups: Retention backups says what it keeps in 1 to 300 bytes.');

        new BackupRetentionPass()->process($container);
    }

    public function testAContainerWithoutTheBundleIsLeftAsItIs(): void
    {
        $container = new ContainerBuilder();
        $container->register(BackupRetentionPass::BACKUPS, stdClass::class);

        new BackupRetentionPass()->process($container);

        self::assertSame(['service_container', BackupRetentionPass::BACKUPS], array_keys($container->getDefinitions()));
    }

    /**
     * @param list<int|string> $counts
     */
    private function backupBundle(ContainerBuilder $container, array $counts): void
    {
        $container->register(BackupRetentionPass::BACKUPS, stdClass::class);
        $container->register(BackupRetentionPass::ROTATION_POLICY, stdClass::class)->setArguments($counts);
    }

    /**
     * @return list<RetentionDuration>
     */
    private function durations(ContainerBuilder $container): array
    {
        $definition = $container->getDefinition(BackupRetentionDurations::class);
        $rotation = $definition->getArgument(0);
        self::assertInstanceOf(Definition::class, $rotation);
        /** @var array{int, int, int, int, string} $counts */
        $counts = $container->getParameterBag()->resolveValue($rotation->getArguments());
        /** @var array{string, string, array<string, string>} $line */
        $line = \array_slice($definition->getArguments(), 1);

        return new BackupRetentionDurations(new BackupRotation(...$counts), ...$line)->durations();
    }

    /**
     * @param array<string, mixed> $config
     */
    private function load(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $extension = new PhilLegalNoticesBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);
        $extension->load([$config], $container);

        return $container;
    }
}
