<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Tests\Unit;

use Phil\EditorialCalendar\AuthorId;
use Phil\EditorialCalendar\Contract\TransitionReader;
use Phil\EditorialCalendar\ItemState;
use Phil\EditorialCalendar\Review\Issue;
use Phil\EditorialCalendar\Review\IssueKind;
use Phil\EditorialCalendar\Transition\NoTransitions;
use Phil\EditorialCalendarBundle\Application\CalendarPages;
use Phil\EditorialCalendarBundle\Application\CalendarQuery;
use Phil\EditorialCalendarBundle\Application\Contract\CalendarAccess;
use Phil\EditorialCalendarBundle\Application\EditorialFeeds;
use Phil\EditorialCalendarBundle\Application\EditorialPlanner;
use Phil\EditorialCalendarBundle\Application\EditorialRights;
use Phil\EditorialCalendarBundle\Application\LocalTime;
use Phil\EditorialCalendarBundle\Application\Publications;
use Phil\EditorialCalendarBundle\Domain\Contract\CalendarRepository;
use Phil\EditorialCalendarBundle\Domain\Contract\FeedTokenRepository;
use Phil\EditorialCalendarBundle\Domain\Event\ItemPlanned;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialItem;
use Phil\EditorialCalendarBundle\Infrastructure\Console\PublishCommand;
use Phil\EditorialCalendarBundle\Infrastructure\DependencyInjection\EditorialCalendarServices;
use Phil\EditorialCalendarBundle\Infrastructure\DependencyInjection\OptionalServicesPass;
use Phil\EditorialCalendarBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\EditorialCalendarBundle\Infrastructure\Http\BatchController;
use Phil\EditorialCalendarBundle\Infrastructure\Http\CalendarController;
use Phil\EditorialCalendarBundle\Infrastructure\Http\FeedController;
use Phil\EditorialCalendarBundle\Infrastructure\Http\FeedFileController;
use Phil\EditorialCalendarBundle\Infrastructure\Http\ItemController;
use Phil\EditorialCalendarBundle\Infrastructure\Http\PageKit;
use Phil\EditorialCalendarBundle\Infrastructure\Privacy\EditorialCalendarPrivacy;
use Phil\EditorialCalendarBundle\Infrastructure\ScheduledTransitions\ScheduledTransitions;
use Phil\EditorialCalendarBundle\Infrastructure\ScheduledTransitions\TransitionHandlerPublisher;
use Phil\EditorialCalendarBundle\Infrastructure\Security\VotersAccess;
use Phil\EditorialCalendarBundle\PhilEditorialCalendarBundle;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\Names;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\RecordingTwig;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\World;
use Phil\ScheduledTransitionsBundle\Application\Scheduler;
use Phil\ScheduledTransitionsBundle\Infrastructure\Doctrine\DoctrineScheduledTransitionRepository;
use Phil\UxKitBundle\Application\RecipeNames;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * The container the bundle builds, with the services of an application or without them.
 */
#[CoversClass(EditorialCalendarServices::class)]
#[CoversClass(OptionalServicesPass::class)]
#[CoversClass(PhilEditorialCalendarBundle::class)]
final class PhilEditorialCalendarBundleTest extends TestCase
{
    /** What an application calls, or what the routes name. */
    private const array PUBLIC = [
        CalendarRepository::class, FeedTokenRepository::class, TransitionReader::class, CalendarAccess::class, LocalTime::class, EditorialPlanner::class, EditorialRights::class, Publications::class,
        CalendarPages::class, EditorialFeeds::class, FeedFileController::class, CalendarController::class, ItemController::class, BatchController::class, FeedController::class,
    ];

    private const array ALL = ['twig', 'translator', 'security.csrf.token_manager', 'ux.twig_component.component_factory', RecipeNames::class, 'security.authorization_checker', 'event_dispatcher'];

    private World $world;

    protected function setUp(): void
    {
        $this->world = new World();
    }

    public function testTheDefaults(): void
    {
        self::assertSame([
            'enabled' => true,
            'entity_manager' => 'default',
            'layout' => '@PhilEditorialCalendar/layout.html.twig',
            'time_zone' => null,
            'first_day' => 1,
            'max_entries' => 1000,
            'per_page' => 50,
            'review' => ['minimum_spacing' => 0, 'maximum_gap' => null],
            'publisher' => null,
            'max_attempts' => 3,
            'transitions' => null,
            'contents' => null,
            'authors' => null,
            'access' => null,
            'feed' => ['domain' => null, 'name' => 'Editorial calendar'],
        ], $this->process([]));
        self::assertSame('phil_editorial_calendar', $this->extension()->getAlias());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, bool}>
     */
    public static function configurations(): iterable
    {
        foreach (['first_day' => [1, 7], 'max_entries' => [1, 5000], 'per_page' => [1, 200], 'max_attempts' => [1, 20]] as $key => [$min, $max]) {
            foreach ([[$min - 1, false], [$min, true], [$max, true], [$max + 1, false]] as [$value, $accepted]) {
                yield $key.' '.$value => [[$key => $value], $accepted];
            }
        }

        foreach ([['minimum_spacing', -1, false], ['minimum_spacing', 0, true], ['maximum_gap', 0, false], ['maximum_gap', 1, true]] as [$key, $value, $accepted]) {
            yield $key.' '.$value => [['review' => [$key => $value]], $accepted];
        }

        foreach (['entity_manager', 'layout'] as $key) {
            yield 'empty '.$key => [[$key => ''], false];
        }

        yield 'empty name' => [['feed' => ['name' => '']], false];

        foreach (['America/Toronto' => true, 'UTC' => true, 'Mars' => false, '' => false, '+02:00' => false] as $zone => $accepted) {
            yield 'zone '.$zone => [['time_zone' => $zone], $accepted];
        }

        foreach ([['site.example', true], ["site.example\r\nX", false], ['', false], ['a b', false], [42, false], [['x'], false]] as $number => [$domain, $accepted]) {
            yield 'domain '.$number => [['feed' => ['domain' => $domain]], $accepted];
        }
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('configurations')]
    public function testTheConfiguration(array $config, bool $accepted): void
    {
        if (!$accepted) {
            $this->expectException(InvalidConfigurationException::class);
        }

        self::assertNotSame([], $this->process($config));
    }

    public function testTheMessagesOfTheRefusals(): void
    {
        foreach (['"Mars" is not a time zone.' => ['time_zone' => 'Mars'], '"a b" is not a host name.' => ['feed' => ['domain' => 'a b']]] as $message => $config) {
            try {
                $this->process($config);
                self::fail('The configuration was accepted.');
            } catch (InvalidConfigurationException $refused) {
                self::assertStringContainsString($message, $refused->getMessage());
            }
        }
    }

    public function testTheEntitiesAndTheAssetsAreNamed(): void
    {
        $container = new ContainerBuilder();
        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);
        self::assertSame([[], []], [$container->getExtensionConfig('doctrine'), $container->getExtensionConfig('asset_mapper')]);

        foreach (['doctrine', 'asset_mapper'] as $alias) {
            $other = self::createStub(ExtensionInterface::class);
            $other->method('getAlias')->willReturn($alias);
            $container->registerExtension($other);
        }

        $extension->prepend($container);
        $root = \dirname(__DIR__, 2);
        self::assertSame([['orm' => ['mappings' => ['PhilEditorialCalendarBundle' => ['type' => 'attribute', 'is_bundle' => false, 'dir' => $root.'/src/Domain/Model', 'prefix' => 'Phil\EditorialCalendarBundle\Domain\Model']]]]], $container->getExtensionConfig('doctrine'));
        $config = $container->getExtensionConfig('asset_mapper')[0] ?? null;
        self::assertIsArray($config);
        $paths = $config['paths'] ?? null;
        self::assertIsArray($paths);
        self::assertSame(['@phil/editorial-calendar-bundle', 'phil-editorial-calendar'], array_values($paths));
        self::assertSame([realpath($root.'/assets/src'), realpath($root.'/assets/styles')], array_map(realpath(...), array_keys($paths)));
    }

    public function testDisabledItKeepsOnlyTheCollationOfItsTables(): void
    {
        $container = $this->compile(['enabled' => false]);
        self::assertFalse($container->getParameter('phil_editorial_calendar.enabled'));
        self::assertSame([BinaryKeysListener::class], array_values(array_filter($container->getServiceIds(), static fn (string $id): bool => str_contains($id, 'EditorialCalendar'))));
        self::assertSame([['event' => 'loadClassMetadata']], $container->getDefinition(BinaryKeysListener::class)->getTag('doctrine.event_listener'));
    }

    public function testEverythingIsThereInAWholeApplication(): void
    {
        $container = $this->compile(['time_zone' => 'Asia/Tokyo', 'feed' => ['domain' => 'site.example']], services: ['logger' => $this->world->logger()]);
        self::assertTrue($container->getParameter('phil_editorial_calendar.enabled'));

        foreach (self::PUBLIC as $id) {
            self::assertInstanceOf($id, $container->get($id));
        }

        foreach ([FeedFileController::class, CalendarController::class, ItemController::class, BatchController::class, FeedController::class] as $controller) {
            self::assertTrue($container->getDefinition($controller)->hasTag('controller.service_arguments'));
        }

        self::assertSame([PublishCommand::class => [['command' => 'phil:editorial-calendar:publish', 'description' => 'Publishes the items and the batches of the editorial calendar whose moment has come']]], $container->findTaggedServiceIds('console.command'));
        self::assertTrue($container->getDefinition(EditorialCalendarPrivacy::class)->isAutoconfigured());
        self::assertInstanceOf(VotersAccess::class, $container->get(CalendarAccess::class));
        self::assertTrue($this->service($container, CalendarAccess::class)->mayView());
        self::assertSame('Asia/Tokyo', $this->service($container, LocalTime::class)->zone->getName());
        self::assertTrue($this->service($container, EditorialFeeds::class)->isEnabled());
        self::assertFalse($this->service($container, Publications::class)->isAutomatic());
        self::assertInstanceOf(NoTransitions::class, $container->get(TransitionReader::class));

        $this->service($container, EditorialPlanner::class)->plan(World::input());
        self::assertInstanceOf(ItemPlanned::class, $this->world->dispatcher->take()[0]);
        $this->world->dispatcher->failure = new RuntimeException('A listener.');
        $this->service($container, EditorialPlanner::class)->plan(World::input());
        self::assertCount(1, $this->world->takeLog());
        $page = $this->service($container, CalendarController::class)->calendar(new Request());
        self::assertSame('@PhilEditorialCalendar/calendar.html.twig', $page->getContent());
        self::assertSame('@PhilEditorialCalendar/layout.html.twig', $this->twig($container)->context['layout']);
    }

    /**
     * Each option reaches the service it is for.
     */
    public function testTheOptionsAreGiven(): void
    {
        $this->world->access->person = 'eve';
        $container = $this->compile([
            'entity_manager' => 'other', 'layout' => 'my.html.twig', 'time_zone' => 'UTC', 'first_day' => 7, 'max_entries' => 1, 'per_page' => 1, 'max_attempts' => 5,
            'review' => ['minimum_spacing' => 60, 'maximum_gap' => 100],
            'publisher' => 'app.publisher', 'contents' => 'app.names', 'authors' => 'app.names', 'access' => 'app.access', 'transitions' => 'app.transitions', 'feed' => ['domain' => 'site.example', 'name' => 'Mine'],
        ], ['twig', 'translator', 'security.csrf.token_manager'], [
            'app.publisher' => $this->world->publisher, 'app.names' => new Names(['ada' => 'Ada']), 'app.access' => $this->world->access, 'app.transitions' => $transitions = new NoTransitions(),
        ]);

        self::assertSame([$this->world->access, $transitions], [$container->get(CalendarAccess::class), $container->get(TransitionReader::class)]);
        $publications = $this->service($container, Publications::class);
        self::assertSame([true, false, true], [$publications->isAutomatic(), $publications->isSpent(4), $publications->isSpent(5)]);
        $pages = $this->service($container, CalendarPages::class);
        self::assertSame(['Ada', ['ada' => 'Ada'], 1], [$pages->author(new AuthorId('ada')), $pages->authorChoices(), $pages->perPage]);

        $this->world->item('One', at: '2026-05-06 10:00');
        $query = new CalendarQuery('week', $pages->today());
        self::assertSame(['2026-05-03', false], [$pages->calendar($query)->period->days[0]->date, $pages->calendar($query)->truncated]);
        self::assertContains(IssueKind::Gap, array_map(static fn (Issue $issue): IssueKind => $issue->kind, $pages->calendar($query)->issues));
        $this->world->item('Two', at: '2026-05-06 10:00');
        self::assertTrue($pages->calendar($query)->truncated);
        $this->service($container, CalendarController::class)->calendar(new Request());
        self::assertSame('my.html.twig', $this->twig($container)->context['layout']);

        $secret = $this->service($container, EditorialFeeds::class)->issue('ada');
        self::assertStringContainsString('X-WR-CALNAME:Mine', (string) $this->service($container, FeedFileController::class)(new Request(), $secret)->getContent());
    }

    public function testThePublicationsTooClose(): void
    {
        $container = $this->compile(['max_entries' => 10, 'time_zone' => 'UTC', 'review' => ['minimum_spacing' => 61]]);
        $this->world->item('One', ItemState::Ready, '2026-05-06 10:00');
        $this->world->item('Two', ItemState::Ready, '2026-05-06 10:01');

        $pages = $this->service($container, CalendarPages::class);
        self::assertSame([IssueKind::TooClose], array_column($pages->calendar(new CalendarQuery('day', $pages->today()))->issues, 'kind'));
    }

    /**
     * @param list<string> $given
     */
    #[DataProvider('applications')]
    public function testThePagesNeedTheirServices(string $layout, array $given, bool $there): void
    {
        $container = $this->compile(['layout' => $layout], $given);

        foreach ([PageKit::class, CalendarController::class, ItemController::class, BatchController::class, FeedController::class] as $page) {
            self::assertSame($there, $container->hasDefinition($page));
        }

        self::assertTrue($container->has(FeedFileController::class));
    }

    /**
     * @return iterable<string, array{string, list<string>, bool}>
     */
    public static function applications(): iterable
    {
        $layout = EditorialCalendarServices::LAYOUT;

        foreach (\array_slice(self::ALL, 0, 5) as $number => $missing) {
            yield 'without '.$missing => [$layout, array_values(array_diff(self::ALL, [$missing])), false];
            // A layout of the application needs no kit.
            yield 'its layout, without '.$missing => ['my.html.twig', array_values(array_diff(self::ALL, [$missing])), $number > 2];
        }

        yield 'nothing' => [$layout, [], false];
    }

    public function testWithNothingOfTheApplication(): void
    {
        $container = $this->compile([], []);
        self::assertFalse($this->service($container, CalendarAccess::class)->mayView());
        self::assertFalse($this->service($container, EditorialFeeds::class)->isEnabled());
        $this->service($container, EditorialPlanner::class)->plan(World::input());
        self::assertInstanceOf(EditorialItem::class, $this->world->calendar->unplaced(1)[0]);
    }

    public function testTheTransitionsOfTheOtherBundleAreShownOnceItIsThere(): void
    {
        self::assertFalse($this->compile([])->hasDefinition(ScheduledTransitions::class));
        $container = $this->compile([], services: [Scheduler::class => new Scheduler(new DoctrineScheduledTransitionRepository($this->world->entityManager), [], $this->world->clock), 'doctrine.orm.entity_manager' => $this->world->entityManager]);
        self::assertInstanceOf(ScheduledTransitions::class, $container->get(TransitionReader::class));
        self::assertCount(1, $container->getDefinition(TransitionHandlerPublisher::class)->getArguments());
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(ContainerBuilder $container, string $id): object
    {
        $service = $container->get($id);
        self::assertInstanceOf($id, $service);

        return $service;
    }

    private function twig(ContainerBuilder $container): RecordingTwig
    {
        $twig = $container->get('twig');
        self::assertInstanceOf(RecordingTwig::class, $twig);

        return $twig;
    }

    /**
     * @param array<string, mixed>  $config
     * @param list<string>          $given    which services of the application are there
     * @param array<string, object> $services its other services
     */
    private function compile(array $config, array $given = self::ALL, array $services = []): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $bundle = new PhilEditorialCalendarBundle();
        $bundle->build($container);
        $this->extension()->load([$config], $container);

        $checker = self::createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturn(true);
        $csrf = self::createStub(CsrfTokenManagerInterface::class);
        $csrf->method('getToken')->willReturn(new CsrfToken('id', 'value'));
        $application = [
            'twig' => new RecordingTwig(),
            'translator' => new stdClass(),
            'security.csrf.token_manager' => $csrf,
            'ux.twig_component.component_factory' => new stdClass(),
            RecipeNames::class => new RecipeNames(),
            'security.authorization_checker' => $checker,
            'event_dispatcher' => $this->world->dispatcher,
        ];
        $manager = \is_string($config['entity_manager'] ?? null) ? $config['entity_manager'] : 'default';
        $all = ['doctrine.orm.'.$manager.'_entity_manager' => $this->world->entityManager, 'clock' => $this->world->clock, 'router' => new UrlGenerator(new RouteCollection(), new RequestContext()), ...$services, ...array_intersect_key($application, array_flip($given))];

        foreach ($all as $id => $service) {
            $container->setDefinition($id, new Definition($service::class)->setSynthetic(true)->setPublic(true));
        }

        $container->getCompilerPassConfig()->setRemovingPasses([]);
        $container->compile(true);

        foreach ($all as $id => $service) {
            $container->set($id, $service);
        }

        return $container;
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array<array-key, mixed>
     */
    private function process(array $config): array
    {
        $extension = $this->extension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);
        $configuration = $extension->getConfiguration([], new ContainerBuilder());
        self::assertInstanceOf(ConfigurationInterface::class, $configuration);

        return new Processor()->processConfiguration($configuration, [$config]);
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilEditorialCalendarBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
