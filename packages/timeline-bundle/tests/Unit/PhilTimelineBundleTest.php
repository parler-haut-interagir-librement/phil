<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Tests\Unit;

use Phil\TimelineBundle\Application\Chronology;
use Phil\TimelineBundle\Application\DateWriter;
use Phil\TimelineBundle\Application\Item;
use Phil\TimelineBundle\Application\StoredEntries;
use Phil\TimelineBundle\Application\Texts;
use Phil\TimelineBundle\Application\TimelineCatalog;
use Phil\TimelineBundle\Domain\Contract\EntrySourceInterface;
use Phil\TimelineBundle\Domain\Contract\EntryStoreInterface;
use Phil\TimelineBundle\Domain\FuzzyDate;
use Phil\TimelineBundle\Domain\ValueObject\Entry;
use Phil\TimelineBundle\Infrastructure\Memory\InMemoryEntryStore;
use Phil\TimelineBundle\Integration\Doctrine\DbalEntryStore;
use Phil\TimelineBundle\Integration\Doctrine\TimelineSchemaListener;
use Phil\TimelineBundle\Integration\Twig\ChronicleExtension;
use Phil\TimelineBundle\Integration\Twig\TimelineExtension;
use Phil\TimelineBundle\PhilTimelineBundle;
use Phil\TimelineBundle\Tests\Unit\Fixture\ArraySource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;

#[CoversClass(PhilTimelineBundle::class)]
final class PhilTimelineBundleTest extends TestCase
{
    public function testTheConfigurationIsEnabledByDefault(): void
    {
        $container = $this->load([]);

        self::assertTrue($container->getParameter('phil_timeline.enabled'));
        self::assertTrue($container->hasDefinition(Chronology::class));
        self::assertTrue($container->getDefinition(Chronology::class)->isPublic());
        self::assertTrue($container->getDefinition(TimelineCatalog::class)->isPublic());
        self::assertTrue($container->getDefinition(DateWriter::class)->isPublic());
        self::assertFalse($container->hasDefinition(StoredEntries::class));
        self::assertFalse($container->hasAlias(EntryStoreInterface::class));
        self::assertTrue($container->getDefinition(TimelineExtension::class)->hasTag('twig.attribute_extension'));
        self::assertTrue($container->getDefinition(TimelineExtension::class)->hasTag('twig.runtime'));
        self::assertFalse($container->hasDefinition(ChronicleExtension::class));
        self::assertSame(ContainerInterface::NULL_ON_INVALID_REFERENCE, $this->reference($container->getDefinition(Texts::class)->getArgument(0))->getInvalidBehavior());
        self::assertSame('translator', (string) $this->reference($container->getDefinition(Texts::class)->getArgument(0)));
        self::assertArrayHasKey(EntrySourceInterface::class, $container->getAutoconfiguredInstanceof());
        self::assertTrue($container->getAutoconfiguredInstanceof()[EntrySourceInterface::class]->hasTag(PhilTimelineBundle::SOURCE_TAG));
    }

    public function testTheConfigurationCanBeDisabled(): void
    {
        $container = $this->load([['enabled' => false, 'timelines' => ['t' => ['title' => 'T']]]]);

        self::assertFalse($container->getParameter('phil_timeline.enabled'));
        self::assertFalse($container->hasDefinition(Chronology::class));
        self::assertSame([], $container->getAutoconfiguredInstanceof());
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_timeline', $this->extension()->getAlias());
    }

    public function testTheMemoryStoreKeepsTheEntriesWrittenByHand(): void
    {
        $container = $this->load([['store' => 'memory', 'timelines' => ['career' => ['title' => 'Career']]]]);

        self::assertSame(InMemoryEntryStore::class, (string) $container->getAlias(EntryStoreInterface::class));
        self::assertTrue($container->getAlias(EntryStoreInterface::class)->isPublic());
        self::assertSame([['method' => 'reset']], $container->getDefinition(InMemoryEntryStore::class)->getTag('kernel.reset'));
        self::assertTrue($container->getDefinition(StoredEntries::class)->hasTag(PhilTimelineBundle::SOURCE_TAG));
        self::assertSame(EntryStoreInterface::class, (string) $this->reference($container->getDefinition(StoredEntries::class)->getArgument(0)));
        self::assertFalse($container->hasDefinition(DbalEntryStore::class));
    }

    public function testTheDoctrineStoreUsesItsConnectionAndPrefix(): void
    {
        $container = $this->load([['store' => 'doctrine', 'connection' => 'archive', 'table_prefix' => 'app_', 'timelines' => ['career' => ['title' => 'Career']]]]);
        $store = $container->getDefinition(DbalEntryStore::class);

        self::assertSame(DbalEntryStore::class, (string) $container->getAlias(EntryStoreInterface::class));
        self::assertTrue($container->getAlias(EntryStoreInterface::class)->isPublic());
        self::assertSame('doctrine.dbal.archive_connection', (string) $this->reference($store->getArgument(0)));
        self::assertSame('app_', $store->getArgument(1));
        $listener = $container->getDefinition(TimelineSchemaListener::class);
        self::assertSame('doctrine.dbal.archive_connection', (string) $this->reference($listener->getArgument(0)));
        self::assertSame('app_', $listener->getArgument(1));
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'archive']], $listener->getTag('doctrine.event_listener'));
        self::assertTrue($container->hasDefinition(StoredEntries::class));
        self::assertFalse($container->hasDefinition(InMemoryEntryStore::class));
    }

    public function testTheDoctrineStoreHasItsDefaults(): void
    {
        $store = $this->load([['store' => 'doctrine']])->getDefinition(DbalEntryStore::class);

        self::assertSame('doctrine.dbal.default_connection', (string) $this->reference($store->getArgument(0)));
        self::assertSame('phil_timeline_', $store->getArgument(1));
    }

    public function testTheChronicleIsAnOption(): void
    {
        $container = $this->load([['chronicle' => true]]);

        self::assertTrue($container->getDefinition(ChronicleExtension::class)->hasTag('twig.attribute_extension'));
        self::assertTrue($container->getDefinition(ChronicleExtension::class)->hasTag('twig.runtime'));
        self::assertSame(Chronology::class, (string) $this->reference($container->getDefinition(ChronicleExtension::class)->getArgument(0)));
    }

    public function testTheTimelinesAreReadFromTheConfiguration(): void
    {
        $container = $this->compiled([[
            'store' => 'memory',
            'timelines' => [
                'career' => [
                    'title' => 'Career',
                    'sources' => ['entered', 'talks'],
                    'max_entries' => 10,
                    'threads' => ['work' => 'Work'],
                    'eras' => [['id' => 'now', 'title' => 'Now', 'start' => '2020']],
                ],
            ],
        ]]);
        $store = $container->get(EntryStoreInterface::class);
        self::assertInstanceOf(EntryStoreInterface::class, $store);
        $store->save('career', new Entry('e1', 'Written', FuzzyDate::parse('2021')));
        $chronology = $container->get(Chronology::class);
        self::assertInstanceOf(Chronology::class, $chronology);
        $view = $chronology->view('career');

        self::assertSame(['Written', 'Talk'], array_map(static fn (Item $item): string => $item->entry->title, $view->items));
        self::assertSame(10, $view->timeline->maxEntries);
        self::assertSame('now', $view->eras[0]->era->id);
        self::assertSame('Work', $view->timeline->threads[0]->label);
        $writer = $container->get(DateWriter::class);
        self::assertInstanceOf(DateWriter::class, $writer);
        self::assertSame('c. 1820', $writer->write(FuzzyDate::parse('1820~')));
    }

    public function testATimelineReadsTheStoreByDefault(): void
    {
        $container = $this->compiled([['store' => 'memory', 'timelines' => ['career' => ['title' => 'Career']]]]);
        $catalog = $container->get(TimelineCatalog::class);
        self::assertInstanceOf(TimelineCatalog::class, $catalog);

        self::assertSame(['entered'], $catalog->get('career')->sources);
        self::assertSame(500, $catalog->get('career')->maxEntries);
    }

    public function testAWrongTimelineStopsTheBuild(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('phil_timeline.timelines: The era "e" ends before it starts.');

        $this->load([['store' => 'memory', 'timelines' => ['t' => ['title' => 'T', 'eras' => [['id' => 'e', 'title' => 'E', 'start' => '2020', 'end' => '2019']]]]]]);
    }

    public function testAWrongDateStopsTheBuild(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('phil_timeline.timelines: "soon" is not a date');

        $this->load([['store' => 'memory', 'timelines' => ['t' => ['title' => 'T', 'eras' => [['id' => 'e', 'title' => 'E', 'start' => 'soon']]]]]]);
    }

    public function testTheEntriesWrittenByHandNeedAStore(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('The timeline "t" reads the source "entered", the entries the store keeps');

        $this->load([['timelines' => ['other' => ['title' => 'O', 'sources' => ['talks']], 't' => ['title' => 'T', 'sources' => ['talks', 'entered']]]]]);
    }

    public function testATimelineOfOtherSourcesNeedsNoStore(): void
    {
        self::assertTrue($this->load([['timelines' => ['t' => ['title' => 'T', 'sources' => ['talks']]]]])->hasDefinition(Chronology::class));
    }

    public function testAWrongPrefixStopsTheBuild(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('phil_timeline.table_prefix is a lowercase letter');

        $this->load([['store' => 'doctrine', 'table_prefix' => 'App']]);
    }

    public function testThePrefixIsReadOnlyByTheDoctrineStore(): void
    {
        self::assertTrue($this->load([['store' => 'memory', 'table_prefix' => 'App']])->hasDefinition(InMemoryEntryStore::class));
    }

    public function testTheStoreCanBeNamedNone(): void
    {
        $container = $this->load([['store' => 'none', 'timelines' => ['t' => ['title' => 'T', 'sources' => ['a']]]]]);

        self::assertFalse($container->hasDefinition(StoredEntries::class));
        self::assertTrue($container->hasDefinition(Chronology::class));
    }

    public function testTheEntriesShownRunFromOneToTenThousand(): void
    {
        self::assertTrue($this->load([['timelines' => ['t' => ['title' => 'T', 'sources' => ['a'], 'max_entries' => 1]]]])->hasDefinition(Chronology::class));
        self::assertTrue($this->load([['timelines' => ['t' => ['title' => 'T', 'sources' => ['a'], 'max_entries' => 10_000]]]])->hasDefinition(Chronology::class));
    }

    public function testNoEntryShownStopsTheBuild(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([['timelines' => ['t' => ['title' => 'T', 'sources' => ['a'], 'max_entries' => 0]]]]);
    }

    public function testTheTwigExtensionsUseTheServicesOfTheBundle(): void
    {
        $arguments = $this->load([[]])->getDefinition(TimelineExtension::class)->getArguments();

        self::assertSame([Chronology::class, DateWriter::class, Texts::class], array_map(fn (mixed $argument): string => (string) $this->reference($argument), $arguments));
    }

    public function testTheDatesAreWrittenByTheTranslatorOfTheApplication(): void
    {
        $container = $this->load([['timelines' => ['t' => ['title' => 'T', 'sources' => ['a']]]]]);
        $container->register('translator', Translator::class)
            ->setArguments(['fr'])
            ->addMethodCall('addLoader', ['array', new Definition(ArrayLoader::class)])
            ->addMethodCall('addResource', ['array', ['date.circa' => 'environ %%date%%'], 'fr', 'phil_timeline'])
            ->setPublic(true);
        $container->compile(true);
        $writer = $container->get(DateWriter::class);
        self::assertInstanceOf(DateWriter::class, $writer);

        self::assertSame('environ 1820', $writer->write(FuzzyDate::parse('1820~'), 'fr'));
    }

    public function testTheBoundsOfTheEntriesShown(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([['timelines' => ['t' => ['title' => 'T', 'sources' => ['a'], 'max_entries' => 10_001]]]]);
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

    /**
     * @param list<array<string, mixed>> $configs
     */
    private function compiled(array $configs): ContainerBuilder
    {
        $container = $this->load($configs);
        $container->register('talk_date', FuzzyDate::class)
            ->setFactory([FuzzyDate::class, 'parse'])
            ->setArguments(['2022']);
        $container->register('talk', Entry::class)
            ->setArguments(['t1', 'Talk', new Reference('talk_date')]);
        $container->register('talks', ArraySource::class)
            ->setArguments(['talks', [new Reference('talk')]])
            ->addTag(PhilTimelineBundle::SOURCE_TAG);
        $container->compile(true);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilTimelineBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }

    private function reference(mixed $argument): Reference
    {
        self::assertInstanceOf(Reference::class, $argument);

        return $argument;
    }
}
