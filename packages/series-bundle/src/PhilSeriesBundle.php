<?php

declare(strict_types=1);

namespace Phil\SeriesBundle;

use Override;
use Phil\SeriesBundle\Application\ReaderPrivacy;
use Phil\SeriesBundle\Application\ReadingTracker;
use Phil\SeriesBundle\Application\SeriesCatalog;
use Phil\SeriesBundle\Application\SeriesEntries;
use Phil\SeriesBundle\Application\SeriesJsonLd;
use Phil\SeriesBundle\Application\SeriesNavigation;
use Phil\SeriesBundle\Application\SeriesSeasons;
use Phil\SeriesBundle\Domain\Contract\SeriesRepositoryInterface;
use Phil\SeriesBundle\Infrastructure\Doctrine\DoctrineSeriesRepository;
use Phil\SeriesBundle\Infrastructure\Memory\InMemorySeriesRepository;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Series of contents in a Symfony application — articles, tutorials, lessons, episodes —: ordered entries and seasons,
 * a table of contents, previous and next, the status and cadence of a series, each member's progress, and entries
 * opened by date, in turn or by drip.
 *
 * ```yaml
 * phil_series:
 *     target_types: [article, lesson, episode]
 * ```
 */
final class PhilSeriesBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_series';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')
                    ->info("Registers the bundle's services.")
                    ->defaultTrue()
                ->end()
                ->enumNode('store')
                    ->info('Where the series are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('entity_manager')
                    ->info('The Doctrine entity manager of the tables.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->arrayNode('target_types')
                    ->info('The target types put in series; every type when empty.')
                    ->scalarPrototype()
                        ->validate()
                            ->ifTrue(static fn (mixed $type): bool => !\is_string($type) || 1 !== preg_match('/^[a-z][a-z0-9_.-]{0,63}$/D', $type))
                            ->thenInvalid('A target type is 1 to 64 lowercase ASCII letters, digits, ".", "_" or "-", starting with a letter: %s.')
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('doctrine')) {
            $container->extension('doctrine', ['orm' => ['mappings' => ['PhilSeriesBundle' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__.'/Domain/Model',
                'prefix' => 'Phil\SeriesBundle\Domain\Model',
            ]]]]);
        }
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{enabled: bool, store: string, entity_manager: string, target_types: list<string>} $config */
        $builder->setParameter('phil_series.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $services = $container->services();

        if ('memory' === $config['store']) {
            $services->set(InMemorySeriesRepository::class);
            $services->alias(SeriesRepositoryInterface::class, InMemorySeriesRepository::class)->public();
        } else {
            $services->set(DoctrineSeriesRepository::class)->args([new Reference(\sprintf('doctrine.orm.%s_entity_manager', $config['entity_manager']))]);
            $services->alias(SeriesRepositoryInterface::class, DoctrineSeriesRepository::class)->public();
        }

        $repository = new Reference(SeriesRepositoryInterface::class);
        $clock = new Reference('phil_series.clock');
        $events = new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE);

        $services->set('phil_series.clock', Clock::class)->factory(Clock::get(...));
        $services->set(SeriesCatalog::class)->args([$repository, $clock, $events])->public();
        $services->set(SeriesSeasons::class)->args([$repository, $clock])->public();
        $services->set(SeriesEntries::class)->args([$repository, $clock, $events, $config['target_types']])->public();
        $services->set(SeriesNavigation::class)->args([$repository, $clock])->public();
        $services->set(ReadingTracker::class)->args([$repository, $clock, $events])->public();
        $services->set(ReaderPrivacy::class)->args([$repository])->public();
        $services->set(SeriesJsonLd::class)->args([$clock])->public();
    }
}
