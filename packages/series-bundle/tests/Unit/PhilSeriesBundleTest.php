<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Tests\Unit;

use Phil\SeriesBundle\Application\ReaderPrivacy;
use Phil\SeriesBundle\Application\ReadingTracker;
use Phil\SeriesBundle\Application\SeriesCatalog;
use Phil\SeriesBundle\Application\SeriesEntries;
use Phil\SeriesBundle\Application\SeriesJsonLd;
use Phil\SeriesBundle\Application\SeriesNavigation;
use Phil\SeriesBundle\Application\SeriesSeasons;
use Phil\SeriesBundle\Domain\Contract\SeriesRepositoryInterface;
use Phil\SeriesBundle\Domain\Exception\TargetNotAllowed;
use Phil\SeriesBundle\Domain\Model\Entry;
use Phil\SeriesBundle\Domain\ValueObject\Target;
use Phil\SeriesBundle\Infrastructure\Doctrine\DoctrineSeriesRepository;
use Phil\SeriesBundle\Infrastructure\Memory\InMemorySeriesRepository;
use Phil\SeriesBundle\PhilSeriesBundle;
use Phil\SeriesBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;
use Uri\WhatWg\Url;

#[CoversClass(PhilSeriesBundle::class)]
final class PhilSeriesBundleTest extends TestCase
{
    use AssertsThrown;

    private const array SERVICES = [SeriesCatalog::class, SeriesSeasons::class, SeriesEntries::class, SeriesNavigation::class, ReadingTracker::class, ReaderPrivacy::class, SeriesJsonLd::class];

    public function testTheConfigurationIsEnabledByDefault(): void
    {
        $container = $this->load([]);

        self::assertTrue($container->getParameter('phil_series.enabled'));

        foreach (self::SERVICES as $service) {
            self::assertTrue($container->getDefinition($service)->isPublic(), $service);
        }
    }

    public function testTheConfigurationCanBeDisabled(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_series.enabled'));
        self::assertFalse($container->hasAlias(SeriesRepositoryInterface::class));
        self::assertFalse($container->hasDefinition('phil_series.clock'));

        foreach (self::SERVICES as $service) {
            self::assertFalse($container->hasDefinition($service), $service);
        }
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_series', $this->extension()->getAlias());
    }

    public function testDoctrineByDefault(): void
    {
        $container = $this->load([]);
        $repository = new Reference(SeriesRepositoryInterface::class);
        $clock = new Reference('phil_series.clock');
        $events = new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE);

        self::assertSame(DoctrineSeriesRepository::class, (string) $container->getAlias(SeriesRepositoryInterface::class));
        self::assertTrue($container->getAlias(SeriesRepositoryInterface::class)->isPublic());
        self::assertEquals([new Reference('doctrine.orm.default_entity_manager')], $container->getDefinition(DoctrineSeriesRepository::class)->getArguments());
        self::assertFalse($container->hasDefinition(InMemorySeriesRepository::class));
        self::assertSame(Clock::class, $container->getDefinition('phil_series.clock')->getClass());
        self::assertSame([Clock::class, 'get'], $container->getDefinition('phil_series.clock')->getFactory());
        self::assertEquals([$repository, $clock, $events], $container->getDefinition(SeriesCatalog::class)->getArguments());
        self::assertEquals([$repository, $clock], $container->getDefinition(SeriesSeasons::class)->getArguments());
        self::assertEquals([$repository, $clock, $events, []], $container->getDefinition(SeriesEntries::class)->getArguments());
        self::assertEquals([$repository, $clock], $container->getDefinition(SeriesNavigation::class)->getArguments());
        self::assertEquals([$repository, $clock, $events], $container->getDefinition(ReadingTracker::class)->getArguments());
        self::assertEquals([$repository], $container->getDefinition(ReaderPrivacy::class)->getArguments());
        self::assertEquals([$clock], $container->getDefinition(SeriesJsonLd::class)->getArguments());
    }

    public function testEveryOption(): void
    {
        $container = $this->load([['store' => 'memory', 'target_types' => ['lesson', 'forum.thread']]]);

        self::assertSame(InMemorySeriesRepository::class, (string) $container->getAlias(SeriesRepositoryInterface::class));
        self::assertTrue($container->getAlias(SeriesRepositoryInterface::class)->isPublic());
        self::assertFalse($container->hasDefinition(DoctrineSeriesRepository::class));
        self::assertSame(['lesson', 'forum.thread'], $container->getDefinition(SeriesEntries::class)->getArgument(3));

        $container = $this->load([['store' => 'doctrine', 'entity_manager' => 'courses']]);
        self::assertEquals([new Reference('doctrine.orm.courses_entity_manager')], $container->getDefinition(DoctrineSeriesRepository::class)->getArguments());
    }

    public function testTheOptionsAreChecked(): void
    {
        foreach ([['store' => 'redis'], ['entity_manager' => '']] as $config) {
            self::assertThrown(InvalidConfigurationException::class, '', fn (): ContainerBuilder => $this->load([$config]));
        }

        foreach (['Lesson', 'les:son', '', '1a', str_repeat('a', 65), 12, "lesson\n"] as $type) {
            self::assertThrown(InvalidConfigurationException::class, 'A target type is 1 to 64 lowercase ASCII letters', fn (): ContainerBuilder => $this->load([['target_types' => [$type]]]));
        }

        self::assertSame([str_repeat('a', 64), 'a.b_c-1'], $this->load([['target_types' => [str_repeat('a', 64), 'a.b_c-1']]])->getDefinition(SeriesEntries::class)->getArgument(3));
    }

    public function testTheDoctrineMappingIsPrepended(): void
    {
        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);

        $container = new ContainerBuilder();
        $extension->prepend($container);
        self::assertSame([], $container->getExtensionConfig('doctrine'));

        $doctrine = self::createStub(ExtensionInterface::class);
        $doctrine->method('getAlias')->willReturn('doctrine');
        $container->registerExtension($doctrine);
        $extension->prepend($container);

        self::assertSame([['orm' => ['mappings' => ['PhilSeriesBundle' => [
            'type' => 'attribute',
            'is_bundle' => false,
            'dir' => \dirname(__DIR__, 2).'/src/Domain/Model',
            'prefix' => 'Phil\SeriesBundle\Domain\Model',
        ]]]]], $container->getExtensionConfig('doctrine'));
    }

    public function testTheServicesWork(): void
    {
        $container = $this->load([['store' => 'memory', 'target_types' => ['lesson']]]);
        $container->compile(true);

        $catalog = $container->get(SeriesCatalog::class);
        self::assertInstanceOf(SeriesCatalog::class, $catalog);
        $series = $catalog->create('Course');

        $seasons = $container->get(SeriesSeasons::class);
        self::assertInstanceOf(SeriesSeasons::class, $seasons);
        $seasons->add($series->id(), 'Part 1');

        $entries = $container->get(SeriesEntries::class);
        self::assertInstanceOf(SeriesEntries::class, $entries);
        $entries->add($series->id(), new Target('lesson', '1'), 'Vectors');
        self::assertThrown(TargetNotAllowed::class, 'episode', static fn (): Entry => $entries->add($series->id(), new Target('episode', '1'), 'Pilot'));

        $navigation = $container->get(SeriesNavigation::class);
        self::assertInstanceOf(SeriesNavigation::class, $navigation);
        self::assertCount(1, $navigation->tableOfContents($series->id())->entries);

        $reading = $container->get(ReadingTracker::class);
        self::assertInstanceOf(ReadingTracker::class, $reading);
        $reading->markRead('ana', new Target('lesson', '1'));
        self::assertTrue($reading->progress('ana', $series->id())->isFinished());

        $privacy = $container->get(ReaderPrivacy::class);
        self::assertInstanceOf(ReaderPrivacy::class, $privacy);
        self::assertSame(2, $privacy->forget('ana'));

        $jsonLd = $container->get(SeriesJsonLd::class);
        self::assertInstanceOf(SeriesJsonLd::class, $jsonLd);
        self::assertSame(1, $jsonLd->partOf($series, new Url('https://example.org/'), $navigation->tableOfContents($series->id())->entries[0])['position']);
        self::assertInstanceOf(InMemorySeriesRepository::class, $container->get(SeriesRepositoryInterface::class));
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
        $extension = new PhilSeriesBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
