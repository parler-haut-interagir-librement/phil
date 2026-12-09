<?php

declare(strict_types=1);

namespace Phil\ReportingBundle\Tests\Unit;

use Phil\ReportingBundle\Application\Contract\ExportStore;
use Phil\ReportingBundle\Application\Contract\JobStore;
use Phil\ReportingBundle\Application\Contract\MetricSource;
use Phil\ReportingBundle\Application\Contract\PayrollSource;
use Phil\ReportingBundle\Application\Contract\ReportDefinition;
use Phil\ReportingBundle\Application\Contract\ReportDelivery;
use Phil\ReportingBundle\Application\Contract\ReportFormat;
use Phil\ReportingBundle\Application\Contract\ScheduledRunLog;
use Phil\ReportingBundle\Application\Contract\SeriesSource;
use Phil\ReportingBundle\Application\Contract\TrainingSource;
use Phil\ReportingBundle\Application\Contract\UnitDirectory;
use Phil\ReportingBundle\Application\Dashboard\Dashboards;
use Phil\ReportingBundle\Application\Periods;
use Phil\ReportingBundle\Application\Report\ReportRunner;
use Phil\ReportingBundle\Application\Report\Reports;
use Phil\ReportingBundle\Application\Report\Schedules;
use Phil\ReportingBundle\Application\Sources;
use Phil\ReportingBundle\Application\Training\QuebecTrainingReport;
use Phil\ReportingBundle\Application\Training\TrainingHeadings;
use Phil\ReportingBundle\Application\Training\TrainingHoursReport;
use Phil\ReportingBundle\Application\Training\TrainingLedger;
use Phil\ReportingBundle\Application\View\ChartDrawing;
use Phil\ReportingBundle\Application\View\MetricReading;
use Phil\ReportingBundle\Infrastructure\Console\ExportReportCommand;
use Phil\ReportingBundle\Infrastructure\Delivery\MailDelivery;
use Phil\ReportingBundle\Infrastructure\Delivery\NotificationDelivery;
use Phil\ReportingBundle\Infrastructure\DependencyInjection\GlobalSenderPass;
use Phil\ReportingBundle\Infrastructure\DependencyInjection\KeyedServicesPass;
use Phil\ReportingBundle\Infrastructure\DependencyInjection\ReportingServices;
use Phil\ReportingBundle\Infrastructure\DependencyInjection\TrainingReportsPass;
use Phil\ReportingBundle\Infrastructure\Format\CsvFormat;
use Phil\ReportingBundle\Infrastructure\Format\JsonFormat;
use Phil\ReportingBundle\Infrastructure\Format\TsvFormat;
use Phil\ReportingBundle\Infrastructure\Http\ChartResponses;
use Phil\ReportingBundle\Infrastructure\Http\ReportResponses;
use Phil\ReportingBundle\Infrastructure\Memory\InMemoryExportStore;
use Phil\ReportingBundle\Infrastructure\Memory\InMemoryJobStore;
use Phil\ReportingBundle\Infrastructure\Memory\InMemoryScheduledRunLog;
use Phil\ReportingBundle\Infrastructure\Messenger\ReportQueue;
use Phil\ReportingBundle\Infrastructure\Messenger\RunReportHandler;
use Phil\ReportingBundle\Infrastructure\Messenger\RunScheduledReportHandler;
use Phil\ReportingBundle\Infrastructure\Scheduler\ReportScheduleProvider;
use Phil\ReportingBundle\Infrastructure\Store\DirectoryExportStore;
use Phil\ReportingBundle\Infrastructure\Store\DirectoryJobStore;
use Phil\ReportingBundle\Infrastructure\Store\DirectoryScheduledRunLog;
use Phil\ReportingBundle\Infrastructure\Twig\Components\ChartComponent;
use Phil\ReportingBundle\Infrastructure\Twig\Components\DashboardComponent;
use Phil\ReportingBundle\Infrastructure\Twig\Components\LiveDashboardComponent;
use Phil\ReportingBundle\Infrastructure\Twig\Components\MetricComponent;
use Phil\ReportingBundle\Infrastructure\Twig\DashboardAccess;
use Phil\ReportingBundle\PhilReportingBundle;
use Phil\ReportingBundle\Tests\Unit\Fixture\ExtensionStub;
use Phil\ReportingBundle\Tests\Unit\Fixture\NullBus;
use Phil\ReportingBundle\Tests\Unit\Fixture\OrdersSource;
use Phil\ReportingBundle\Tests\Unit\Fixture\RecordingDelivery;
use Phil\ReportingBundle\Tests\Unit\Fixture\SalesReport;
use Phil\ReportingBundle\Tests\Unit\Fixture\Trainings;
use Phil\ReportingBundle\Tests\Unit\Fixture\VisitsSource;
use Phil\SvgChart\Contract\Rasterizer;
use Phil\SvgChart\Raster\ResvgRasterizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\Argument\ServiceLocatorArgument;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * @phpstan-import-type Config from ReportingServices
 */
#[CoversClass(PhilReportingBundle::class)]
#[CoversClass(ReportingServices::class)]
#[CoversClass(KeyedServicesPass::class)]
#[CoversClass(TrainingReportsPass::class)]
final class PhilReportingBundleTest extends TestCase
{
    public function testTheServices(): void
    {
        $container = $this->load([]);

        self::assertSame('phil_reporting', $this->extension()->getAlias());
        self::assertSame([
            'service_container',
            CsvFormat::class, TsvFormat::class, JsonFormat::class,
            Periods::class, Sources::class, Dashboards::class, ChartDrawing::class, MetricReading::class, Reports::class, Schedules::class,
            TrainingLedger::class, TrainingHeadings::class, TrainingHoursReport::class, QuebecTrainingReport::class,
            DirectoryJobStore::class, DirectoryExportStore::class, DirectoryScheduledRunLog::class,
            ReportRunner::class,
            DashboardAccess::class, MetricComponent::class, ChartComponent::class, DashboardComponent::class, LiveDashboardComponent::class,
            ReportQueue::class, RunReportHandler::class, RunScheduledReportHandler::class,
            ExportReportCommand::class, ReportResponses::class, ChartResponses::class,
        ], array_keys($container->getDefinitions()));

        foreach ([CsvFormat::class => 'csv', TsvFormat::class => 'tsv', JsonFormat::class => 'json'] as $format => $key) {
            self::assertSame([['key' => $key]], $container->getDefinition($format)->getTag('phil_reporting.format'));
        }

        self::assertEquals([new Reference('clock'), 'UTC'], $container->getDefinition(Periods::class)->getArguments());
        self::assertEquals([$this->locator('phil_reporting.metric_source'), $this->locator('phil_reporting.series_source')], $container->getDefinition(Sources::class)->getArguments());
        self::assertSame([[Dashboards::class, 'fromConfig'], [[]]], [$container->getDefinition(Dashboards::class)->getFactory(), $container->getDefinition(Dashboards::class)->getArguments()]);
        self::assertEquals([640, 320, new Reference(Rasterizer::class, ContainerInterface::NULL_ON_INVALID_REFERENCE), 2], $container->getDefinition(ChartDrawing::class)->getArguments());
        self::assertFalse($container->hasDefinition(ResvgRasterizer::class));
        self::assertFalse($container->hasAlias(Rasterizer::class));
        self::assertEquals([$this->locator('phil_reporting.report'), $this->locator('phil_reporting.format'), 100_000], $container->getDefinition(Reports::class)->getArguments());
        self::assertEquals([[Schedules::class, 'fromConfig'], [[], new Reference(Periods::class)]], [$container->getDefinition(Schedules::class)->getFactory(), $container->getDefinition(Schedules::class)->getArguments()]);
        self::assertEquals([new Reference(TrainingSource::class), new Reference(UnitDirectory::class, ContainerInterface::NULL_ON_INVALID_REFERENCE)], $container->getDefinition(TrainingLedger::class)->getArguments());
        self::assertEquals([new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE)], $container->getDefinition(TrainingHeadings::class)->getArguments());
        self::assertEquals([new Reference(TrainingLedger::class), new Reference(TrainingHeadings::class)], $container->getDefinition(TrainingHoursReport::class)->getArguments());
        self::assertSame([['key' => 'training_hours']], $container->getDefinition(TrainingHoursReport::class)->getTag('phil_reporting.report'));
        self::assertEquals([
            new Reference(TrainingLedger::class),
            new Reference(TrainingHeadings::class),
            new Reference(PayrollSource::class, ContainerInterface::NULL_ON_INVALID_REFERENCE),
            200_000_000,
        ], $container->getDefinition(QuebecTrainingReport::class)->getArguments());
        self::assertSame([['key' => 'training_quebec_1_percent']], $container->getDefinition(QuebecTrainingReport::class)->getTag('phil_reporting.report'));
        self::assertSame(['%kernel.project_dir%/var/phil_reporting/jobs', true], $container->getDefinition(DirectoryJobStore::class)->getArguments());
        self::assertSame(['%kernel.project_dir%/var/phil_reporting/exports', true], $container->getDefinition(DirectoryExportStore::class)->getArguments());
        self::assertSame(['%kernel.project_dir%/var/phil_reporting/runs', true], $container->getDefinition(DirectoryScheduledRunLog::class)->getArguments());
        self::assertSame([DirectoryScheduledRunLog::class, true], [(string) $container->getAlias(ScheduledRunLog::class), $container->getAlias(ScheduledRunLog::class)->isPublic()]);
        self::assertSame([DirectoryJobStore::class, true], [(string) $container->getAlias(JobStore::class), $container->getAlias(JobStore::class)->isPublic()]);
        self::assertSame([DirectoryExportStore::class, true], [(string) $container->getAlias(ExportStore::class), $container->getAlias(ExportStore::class)->isPublic()]);
        self::assertEquals([
            new Reference(Reports::class),
            new Reference(JobStore::class),
            new Reference(ExportStore::class),
            $this->locator('phil_reporting.delivery'),
            new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            false,
        ], $container->getDefinition(ReportRunner::class)->getArguments());
        self::assertEquals([new Reference(Dashboards::class), new Reference('security.authorization_checker', ContainerInterface::NULL_ON_INVALID_REFERENCE)], $container->getDefinition(DashboardAccess::class)->getArguments());
        self::assertEquals([new Reference(Sources::class), new Reference(Periods::class), new Reference(MetricReading::class), new Reference(ReportingServices::LOCALE_SWITCHER, ContainerInterface::NULL_ON_INVALID_REFERENCE)], $container->getDefinition(MetricComponent::class)->getArguments());
        self::assertEquals([new Reference(Sources::class), new Reference(Periods::class), new Reference(ChartDrawing::class), new Reference(MetricReading::class), new Reference(ReportingServices::LOCALE_SWITCHER, ContainerInterface::NULL_ON_INVALID_REFERENCE)], $container->getDefinition(ChartComponent::class)->getArguments());

        foreach ([DashboardComponent::class, LiveDashboardComponent::class] as $component) {
            self::assertEquals([new Reference(DashboardAccess::class), new Reference(Periods::class)], $container->getDefinition($component)->getArguments());
        }

        foreach ([MetricComponent::class, ChartComponent::class, DashboardComponent::class, LiveDashboardComponent::class] as $component) {
            self::assertTrue($container->getDefinition($component)->isAutoconfigured(), $component);
        }

        self::assertEquals([new Reference(JobStore::class), new Reference(MessageBusInterface::class)], $container->getDefinition(ReportQueue::class)->getArguments());
        self::assertEquals([new Reference(ReportRunner::class), new Reference(JobStore::class)], $container->getDefinition(RunReportHandler::class)->getArguments());
        self::assertEquals([new Reference(Schedules::class), new Reference(ReportQueue::class), new Reference(ScheduledRunLog::class)], $container->getDefinition(RunScheduledReportHandler::class)->getArguments());
        self::assertSame([[]], $container->getDefinition(RunReportHandler::class)->getTag('messenger.message_handler'));
        self::assertSame([[]], $container->getDefinition(RunScheduledReportHandler::class)->getTag('messenger.message_handler'));
        self::assertEquals([new Reference(Reports::class), new Reference(Periods::class)], $container->getDefinition(ExportReportCommand::class)->getArguments());
        self::assertSame([[]], $container->getDefinition(ExportReportCommand::class)->getTag('console.command'));
        self::assertEquals([new Reference(Reports::class)], $container->getDefinition(ReportResponses::class)->getArguments());
        self::assertEquals([new Reference(Sources::class), new Reference(ChartDrawing::class)], $container->getDefinition(ChartResponses::class)->getArguments());

        foreach ([Periods::class, Sources::class, Dashboards::class, Reports::class, Schedules::class, ReportRunner::class, ReportQueue::class, ReportResponses::class, ChartResponses::class] as $public) {
            self::assertTrue($container->getDefinition($public)->isPublic(), $public);
        }

        foreach ([CsvFormat::class, ChartDrawing::class, MetricReading::class, DirectoryJobStore::class, DashboardAccess::class, RunReportHandler::class, ExportReportCommand::class, TrainingLedger::class, TrainingHeadings::class, TrainingHoursReport::class, QuebecTrainingReport::class] as $private) {
            self::assertFalse($container->getDefinition($private)->isPublic(), $private);
        }

        foreach ([
            MetricSource::class => 'phil_reporting.metric_source',
            SeriesSource::class => 'phil_reporting.series_source',
            ReportDefinition::class => 'phil_reporting.report',
            ReportFormat::class => 'phil_reporting.format',
            ReportDelivery::class => 'phil_reporting.delivery',
        ] as $interface => $tag) {
            self::assertSame([$tag => [[]]], $container->getAutoconfiguredInstanceof()[$interface]->getTags());
        }
    }

    public function testTheConfigurationReachesTheServices(): void
    {
        $container = $this->load([
            'timezone' => 'America/Toronto',
            'chart' => ['width' => 800, 'height' => 400],
            'max_rows' => 50,
            'store' => 'memory',
            'keep_delivered' => true,
            'mail' => ['from' => 'reports@example.com'],
            'notification' => ['channels' => ['chat/slack']],
            'dashboards' => ['sales' => ['title' => 'Sales', 'periods' => ['this_month', 'this_month', 'last_month'], 'period' => 'last_month', 'widgets' => [['metric' => 'orders'], ['series' => 'visits', 'chart' => 'line', 'render' => 'table']]]],
            'schedules' => ['monthly' => ['report' => 'sales', 'every' => '1 month']],
        ]);

        self::assertSame('America/Toronto', $container->getDefinition(Periods::class)->getArgument(1));
        self::assertSame([800, 400], \array_slice($container->getDefinition(ChartDrawing::class)->getArguments(), 0, 2));
        self::assertSame(50, $container->getDefinition(Reports::class)->getArgument(2));
        self::assertTrue($container->getDefinition(ReportRunner::class)->getArgument(5));
        self::assertSame([InMemoryJobStore::class, true], [(string) $container->getAlias(JobStore::class), $container->getAlias(JobStore::class)->isPublic()]);
        self::assertSame([InMemoryExportStore::class, true], [(string) $container->getAlias(ExportStore::class), $container->getAlias(ExportStore::class)->isPublic()]);
        self::assertSame([['method' => 'reset']], $container->getDefinition(InMemoryJobStore::class)->getTag('kernel.reset'));
        self::assertSame([['method' => 'reset']], $container->getDefinition(InMemoryExportStore::class)->getTag('kernel.reset'));
        self::assertSame([InMemoryScheduledRunLog::class, true], [(string) $container->getAlias(ScheduledRunLog::class), $container->getAlias(ScheduledRunLog::class)->isPublic()]);
        self::assertSame([['method' => 'reset']], $container->getDefinition(InMemoryScheduledRunLog::class)->getTag('kernel.reset'));
        self::assertFalse($container->hasDefinition(DirectoryJobStore::class));
        self::assertFalse($container->hasDefinition(DirectoryScheduledRunLog::class));
        self::assertEquals([new Reference('mailer.transports'), new Reference(Reports::class), 'reports@example.com', new Reference(ChartDrawing::class), new Reference(Sources::class)], $container->getDefinition(MailDelivery::class)->getArguments());
        self::assertSame([['key' => 'mail']], $container->getDefinition(MailDelivery::class)->getTag('phil_reporting.delivery'));
        self::assertEquals([new Reference('notifier'), new Reference(Reports::class), ['chat/slack']], $container->getDefinition(NotificationDelivery::class)->getArguments());
        self::assertSame([['key' => 'notification']], $container->getDefinition(NotificationDelivery::class)->getTag('phil_reporting.delivery'));
        self::assertEquals([new Reference(Schedules::class)], $container->getDefinition(ReportScheduleProvider::class)->getArguments());
        self::assertSame([['name' => 'phil_reporting']], $container->getDefinition(ReportScheduleProvider::class)->getTag('scheduler.schedule_provider'));
        self::assertSame([[
            'monthly' => ['report' => 'sales', 'every' => '1 month', 'format' => 'csv', 'from' => null, 'period' => 'last_month', 'delivery' => null, 'recipients' => [], 'parameters' => []],
        ]], \array_slice($container->getDefinition(Schedules::class)->getArguments(), 0, 1));
        self::assertSame(['sales' => [
            'title' => 'Sales',
            'periods' => ['this_month', 'last_month'],
            'period' => 'last_month',
            'widgets' => [
                ['metric' => 'orders', 'series' => null, 'title' => '', 'compare' => false, 'chart' => 'bar', 'render' => 'svg'],
                ['series' => 'visits', 'chart' => 'line', 'render' => 'table', 'metric' => null, 'title' => '', 'compare' => false],
            ],
            'role' => null,
        ]], $container->getDefinition(Dashboards::class)->getArgument(0));

        $only = $this->load(['dashboards' => ['d' => ['title' => 'D', 'period' => 'today']]]);
        self::assertEquals(['d' => ['title' => 'D', 'role' => null, 'period' => 'today', 'periods' => ['today'], 'widgets' => []]], $only->getDefinition(Dashboards::class)->getArgument(0));
        self::assertFalse($only->hasDefinition(MailDelivery::class));
        self::assertFalse($only->hasDefinition(NotificationDelivery::class));
        self::assertFalse($only->hasDefinition(ReportScheduleProvider::class));
    }

    public function testABadConfigurationIsRefused(): void
    {
        foreach ([
            'is not a time zone identifier' => ['timezone' => 'Mars/Olympus'],
            'is not a time zone identifier ' => ['timezone' => 12],
            'The value 99 is too small' => ['chart' => ['width' => 99]],
            'The value 4001 is too big' => ['chart' => ['width' => 4001]],
            'The value 99 is too small ' => ['chart' => ['height' => 99]],
            'The value 4001 is too big ' => ['chart' => ['height' => 4001]],
            'The value 0 is too small' => ['max_rows' => 0],
            'The value 10000001 is too big' => ['max_rows' => 10_000_001],
            'The value "redis" is not allowed' => ['store' => 'redis'],
            'cannot contain an empty value' => ['directory' => ''],
            'The sender of the "mail" delivery is an address; leave it out for the Mailer\'s global "From" header.' => ['mail' => ['from' => '']],
            'A widget names either a "metric" or a "series" source.' => ['dashboards' => ['d' => ['title' => 'D', 'widgets' => [['metric' => 'a', 'series' => 'b']]]]],
            'A widget names either a "metric" or a "series" source. ' => ['dashboards' => ['d' => ['title' => 'D', 'widgets' => [['title' => 'nothing']]]]],
            "A dashboard's period is among the periods it offers." => ['dashboards' => ['d' => ['title' => 'D', 'period' => 'today', 'periods' => ['this_month']]]],
            'A dashboard is named by 1 to 64 letters, digits, dots, dashes or underscores.' => ['dashboards' => ['a b' => ['title' => 'D']]],
            'A schedule is named by 1 to 64 letters, digits, dots, dashes or underscores.' => ['schedules' => ['a/b' => ['report' => 'r', 'every' => '1 day']]],
            'The value "fortnight" is not allowed' => ['schedules' => ['s' => ['report' => 'r', 'every' => '1 day', 'period' => 'fortnight']]],
            'The value "radar" is not allowed' => ['dashboards' => ['d' => ['title' => 'D', 'widgets' => [['series' => 's', 'chart' => 'radar']]]]],
            'The child config "title" under' => ['dashboards' => ['d' => []]],
            'The value 0 is too small for path "phil_reporting.png.scale"' => ['png' => ['scale' => 0]],
            'The value 5 is too big for path "phil_reporting.png.scale"' => ['png' => ['scale' => 5]],
            'The value 0 is too small for path "phil_reporting.png.max_pixels"' => ['png' => ['max_pixels' => 0]],
            'The value 67108865 is too big for path "phil_reporting.png.max_pixels"' => ['png' => ['max_pixels' => 67_108_865]],
            'The path "phil_reporting.png.fonts.0" cannot contain an empty value' => ['png' => ['fonts' => ['']]],
        ] as $message => $config) {
            try {
                $this->load($config);
                self::fail($message);
            } catch (InvalidConfigurationException $invalidConfigurationException) {
                self::assertStringContainsString(trim($message), $invalidConfigurationException->getMessage());
            }
        }

        self::assertTrue($this->load(['mail' => ['enabled' => false]])->hasDefinition(Periods::class));
        self::assertNull($this->load(['mail' => ['enabled' => true]])->getDefinition(MailDelivery::class)->getArgument(2));
        self::assertSame([100, 100], \array_slice($this->load(['chart' => ['width' => 100, 'height' => 100]])->getDefinition(ChartDrawing::class)->getArguments(), 0, 2));
        self::assertSame([4000, 4000], \array_slice($this->load(['chart' => ['width' => 4000, 'height' => 4000]])->getDefinition(ChartDrawing::class)->getArguments(), 0, 2));
        self::assertSame(1, $this->load(['png' => ['scale' => 1]])->getDefinition(ChartDrawing::class)->getArgument(3));
        self::assertSame(4, $this->load(['png' => ['scale' => 4]])->getDefinition(ChartDrawing::class)->getArgument(3));
        self::assertSame(1, $this->load(['max_rows' => 1])->getDefinition(Reports::class)->getArgument(2));
        self::assertSame(10_000_000, $this->load(['max_rows' => 10_000_000])->getDefinition(Reports::class)->getArgument(2));
        self::assertTrue($this->load(['store' => 'directory'])->hasDefinition(DirectoryJobStore::class));
        $open = $this->load(['tighten_open_directory' => false]);
        self::assertFalse($open->getDefinition(DirectoryJobStore::class)->getArgument(1));
        self::assertFalse($open->getDefinition(DirectoryExportStore::class)->getArgument(1));
        self::assertFalse($open->getDefinition(DirectoryScheduledRunLog::class)->getArgument(1));
        self::assertSame('Europe/Kiev', $this->load(['timezone' => 'Europe/Kiev'])->getDefinition(Periods::class)->getArgument(1));
        $name = 'd-1.x_'.str_repeat('a', 58);
        self::assertEquals([$name => ['title' => 'D', 'role' => null, 'period' => 'last_30_days', 'periods' => ['last_30_days'], 'widgets' => []]], $this->load(['dashboards' => [$name => ['title' => 'D']]])->getDefinition(Dashboards::class)->getArgument(0));
    }

    public function testThePngChartsNeedFontsAndTheExtension(): void
    {
        $font = \dirname(__DIR__).'/Fixtures/fonts/test.ttf';
        $container = $this->load(['png' => ['fonts' => [$font], 'max_pixels' => 1_000_000]]);

        self::assertSame(ResvgRasterizer::isAvailable(), $container->hasDefinition(ResvgRasterizer::class));
        self::assertSame(ResvgRasterizer::isAvailable(), $container->hasAlias(Rasterizer::class));

        if (ResvgRasterizer::isAvailable()) {
            self::assertSame([[$font], 1_048_576, 1_000_000], $container->getDefinition(ResvgRasterizer::class)->getArguments());
            self::assertSame(ResvgRasterizer::class, (string) $container->getAlias(Rasterizer::class));
        }

        self::assertFalse($this->load(['png' => ['max_pixels' => 1_000_000]])->hasDefinition(ResvgRasterizer::class));
    }

    public function testThePngRasterizerIsRegisteredWhereTheExtensionIsLoadedWhateverTheTestMachine(): void
    {
        $font = \dirname(__DIR__).'/Fixtures/fonts/test.ttf';
        $config = $this->processed(['png' => ['fonts' => [$font]]]);
        self::assertSame(16_777_216, $config['png']['max_pixels']);

        $loaded = new ContainerBuilder();
        ReportingServices::register($loaded, $config, static fn (): bool => true);
        self::assertSame([[$font], 1_048_576, 16_777_216], $loaded->getDefinition(ResvgRasterizer::class)->getArguments());
        self::assertSame(ResvgRasterizer::class, (string) $loaded->getAlias(Rasterizer::class));

        $absent = new ContainerBuilder();
        ReportingServices::register($absent, $config, static fn (): bool => false);
        self::assertFalse($absent->hasDefinition(ResvgRasterizer::class));
        self::assertFalse($absent->hasAlias(Rasterizer::class));

        $noFonts = new ContainerBuilder();
        ReportingServices::register($noFonts, $this->processed([]), static fn (): bool => true);
        self::assertFalse($noFonts->hasDefinition(ResvgRasterizer::class));

        self::assertSame(1, $this->processed(['png' => ['max_pixels' => 1]])['png']['max_pixels']);
    }

    public function testTheStylesheetIsMappedForAssetMapper(): void
    {
        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $container = new ContainerBuilder();
        $container->registerExtension(new ExtensionStub('framework'));
        $container->registerExtension(new ExtensionStub('asset_mapper'));
        $container->registerExtension($extension);

        $extension->prepend($container);

        self::assertSame([['paths' => [\dirname(__DIR__, 2).'/assets/styles' => 'phil-reporting']]], $container->getExtensionConfig('asset_mapper'));
        self::assertSame([], $container->getExtensionConfig('framework'));
    }

    public function testNoPathIsWrittenWithoutAssetMapperBundle(): void
    {
        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $container = new ContainerBuilder();
        $container->registerExtension(new ExtensionStub('framework'));
        $container->registerExtension($extension);

        $extension->prepend($container);

        self::assertSame([], $container->getExtensionConfig('framework'));
        self::assertSame([], $container->getExtensionConfig('asset_mapper'));
    }

    public function testTheKeysOfTheTaggedServices(): void
    {
        $container = new ContainerBuilder();
        new PhilReportingBundle()->build($container);
        self::assertCount(1, array_filter($container->getCompilerPassConfig()->getBeforeOptimizationPasses(), static fn (object $pass): bool => $pass instanceof KeyedServicesPass));
        self::assertCount(1, array_filter($container->getCompilerPassConfig()->getBeforeOptimizationPasses(), static fn (object $pass): bool => $pass instanceof TrainingReportsPass));
        self::assertCount(1, array_filter($container->getCompilerPassConfig()->getBeforeOptimizationPasses(), static fn (object $pass): bool => $pass instanceof GlobalSenderPass));

        $this->extension()->load([['store' => 'memory']], $container);
        $container->register('clock', MockClock::class)->setArguments(['2026-11-08 10:00:00 UTC']);
        $container->register(MessageBusInterface::class, NullBus::class);
        $container->register(OrdersSource::class)->setAutoconfigured(true);
        $container->register('visits', VisitsSource::class)->setAutoconfigured(true);
        $container->register('renamed', OrdersSource::class)->addTag('phil_reporting.metric_source', ['key' => 'orders_too']);
        $container->setParameter('report.class', SalesReport::class);
        $container->register('report', '%report.class%')->setAutoconfigured(true);
        $container->register(RecordingDelivery::class)->setAutoconfigured(true);
        $container->compile(true);

        $sources = $container->get(Sources::class);
        self::assertInstanceOf(Sources::class, $sources);
        self::assertSame(['orders', 'orders_too'], $sources->metricKeys());
        self::assertSame(['visits'], $sources->seriesKeys());
        self::assertInstanceOf(VisitsSource::class, $sources->series('visits'));
        $reports = $container->get(Reports::class);
        self::assertInstanceOf(Reports::class, $reports);
        self::assertSame(['sales'], $reports->keys());
        self::assertInstanceOf(JsonFormat::class, $reports->format('json'));
        self::assertInstanceOf(TsvFormat::class, $reports->format('tsv'));
    }

    public function testTheTrainingReportsOfAnApplicationThatHasATrainingSource(): void
    {
        $container = new ContainerBuilder();
        new PhilReportingBundle()->build($container);
        $this->extension()->load([['store' => 'memory']], $container);
        $container->register('clock', MockClock::class)->setArguments(['2026-11-08 10:00:00 UTC']);
        $container->register(MessageBusInterface::class, NullBus::class);
        $container->register(TrainingSource::class, Trainings::class);
        $container->compile(true);

        $reports = $container->get(Reports::class);
        self::assertInstanceOf(Reports::class, $reports);
        self::assertSame(['training_hours', 'training_quebec_1_percent'], $reports->keys());
        self::assertInstanceOf(TrainingHoursReport::class, $reports->definition('training_hours'));
        self::assertInstanceOf(QuebecTrainingReport::class, $reports->definition('training_quebec_1_percent'));
    }

    public function testTheTrainingReportsAreLeftOutWithoutATrainingSource(): void
    {
        $container = $this->load([]);
        new TrainingReportsPass()->process($container);

        foreach ([TrainingHoursReport::class, QuebecTrainingReport::class, TrainingLedger::class, TrainingHeadings::class] as $removed) {
            self::assertFalse($container->hasDefinition($removed), $removed);
        }

        self::assertTrue($container->hasDefinition(Reports::class));

        $container = $this->load([]);
        $container->setAlias(TrainingSource::class, 'app.trainings');
        new TrainingReportsPass()->process($container);

        foreach ([TrainingHoursReport::class, QuebecTrainingReport::class, TrainingLedger::class, TrainingHeadings::class] as $kept) {
            self::assertTrue($container->hasDefinition($kept), $kept);
        }
    }

    public function testATaggedServiceOfTheWrongKind(): void
    {
        $container = new ContainerBuilder();
        $container->register('wrong', VisitsSource::class)->addTag('phil_reporting.metric_source');

        $this->expectExceptionObject(new InvalidArgumentException(\sprintf('The service "wrong" is tagged "phil_reporting.metric_source" but does not implement %s.', MetricSource::class)));

        new KeyedServicesPass()->process($container);
    }

    public function testAServiceNamedByItsClass(): void
    {
        $container = new ContainerBuilder();
        $container->setDefinition(OrdersSource::class, new Definition())->addTag('phil_reporting.metric_source')->addTag('phil_reporting.metric_source', ['key' => 'second']);

        new KeyedServicesPass()->process($container);

        self::assertSame([['key' => 'orders'], ['key' => 'second']], $container->getDefinition(OrdersSource::class)->getTag('phil_reporting.metric_source'));
    }

    private function locator(string $tag): ServiceLocatorArgument
    {
        return new ServiceLocatorArgument(new TaggedIteratorArgument($tag, 'key', true));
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

    /**
     * @param array<string, mixed> $config
     *
     * @return Config
     */
    private function processed(array $config): array
    {
        $extension = $this->extension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);
        $configuration = $extension->getConfiguration([], new ContainerBuilder());
        self::assertNotNull($configuration);

        /** @var Config */
        return new Processor()->processConfiguration($configuration, [$config]);
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilReportingBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
