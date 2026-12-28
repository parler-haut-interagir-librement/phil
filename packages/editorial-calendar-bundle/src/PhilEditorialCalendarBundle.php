<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle;

use Override;
use Phil\EditorialCalendar\Exception\InvalidItem;
use Phil\EditorialCalendar\ICalendar\ICalendarWriter;
use Phil\EditorialCalendarBundle\Infrastructure\DependencyInjection\EditorialCalendarServices;
use Phil\EditorialCalendarBundle\Infrastructure\DependencyInjection\OptionalServicesPass;
use Phil\EditorialCalendarBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/**
 * The editorial calendar of `phil/editorial-calendar`, kept with Doctrine: its pages, its batches published whole or
 * not at all, and its secret iCalendar addresses.
 *
 * ```yaml
 * phil_editorial_calendar:
 *     time_zone: America/Toronto
 *     publisher: App\Editorial\ArticlePublisher
 * ```
 */
final class PhilEditorialCalendarBundle extends AbstractBundle
{
    private const string ASSETS = __DIR__.'/../assets';

    #[Override]
    protected string $extensionAlias = 'phil_editorial_calendar';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')
                    ->info("Registers the bundle's services.")
                    ->defaultTrue()
                ->end()
                ->scalarNode('entity_manager')
                    ->info('The Doctrine entity manager of the tables.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->scalarNode('layout')
                    ->info('The template the pages extend, with the blocks "title" and "content".')
                    ->cannotBeEmpty()
                    ->defaultValue(EditorialCalendarServices::LAYOUT)
                ->end()
                ->scalarNode('time_zone')
                    ->info('The time zone people plan in, such as "America/Toronto"; the one of PHP when null.')
                    ->defaultNull()
                    ->validate()
                        ->ifTrue(static fn (mixed $zone): bool => null !== $zone && !\in_array($zone, timezone_identifiers_list(), true))
                        ->thenInvalid('%s is not a time zone.')
                    ->end()
                ->end()
                ->integerNode('first_day')
                    ->info('The first day of a week, from 1 for Monday to 7 for Sunday.')
                    ->min(1)
                    ->max(7)
                    ->defaultValue(1)
                ->end()
                ->integerNode('max_entries')
                    ->info('How many items alone, and how many batches, a period shows at most.')
                    ->min(1)
                    ->max(5000)
                    ->defaultValue(1000)
                ->end()
                ->integerNode('per_page')
                    ->info('How many items or batches a page of a list has.')
                    ->min(1)
                    ->max(200)
                    ->defaultValue(50)
                ->end()
                ->arrayNode('review')
                    ->info('What the calendar warns about, besides repeated contents and items not ready.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('minimum_spacing')->info('The seconds wanted at least between two publications; 0 to ignore their spacing.')->min(0)->defaultValue(0)->end()
                        ->integerNode('maximum_gap')->info('The seconds without a publication beyond which a gap is reported; none when null.')->min(1)->defaultNull()->end()
                    ->end()
                ->end()
                ->scalarNode('publisher')
                    ->info('The service, a ContentPublisher, that publishes the contents; when null, the calendar only records what people publish, and nothing goes out alone.')
                    ->defaultNull()
                ->end()
                ->integerNode('max_attempts')
                    ->info('How many times a due publication is tried before it waits for a person.')
                    ->min(1)
                    ->max(20)
                    ->defaultValue(3)
                ->end()
                ->scalarNode('transitions')
                    ->info('The service, a TransitionReader, of the transitions shown beside the items; those of phil/scheduled-transitions-bundle when null.')
                    ->defaultNull()
                ->end()
                ->scalarNode('contents')
                    ->info('The service, a ContentLibrary, that gives the titles and the addresses of the contents.')
                    ->defaultNull()
                ->end()
                ->scalarNode('authors')
                    ->info('The service, an AuthorDirectory, that gives the names of the authors.')
                    ->defaultNull()
                ->end()
                ->scalarNode('access')
                    ->info('The service, a CalendarAccess, that says who sees, plans and publishes; the voters when null.')
                    ->defaultNull()
                ->end()
                ->arrayNode('feed')
                    ->info('The secret iCalendar addresses.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('domain')
                            ->info('The host name in the identifiers of the events, which must never change; no address is given when null.')
                            ->defaultNull()
                            ->validate()
                                ->ifTrue(static fn (mixed $domain): bool => null !== $domain && !self::isDomain($domain))
                                ->thenInvalid('%s is not a host name.')
                            ->end()
                        ->end()
                        ->scalarNode('name')->info('The name of the calendar in the application that subscribes.')->cannotBeEmpty()->defaultValue('Editorial calendar')->end()
                    ->end()
                ->end()
            ->end();
    }

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new OptionalServicesPass());
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('doctrine')) {
            $container->extension('doctrine', ['orm' => ['mappings' => ['PhilEditorialCalendarBundle' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__.'/Domain/Model',
                'prefix' => 'Phil\EditorialCalendarBundle\Domain\Model',
            ]]]]);
        }

        // The controller under the name Symfony UX gives the controllers of a package, and the stylesheet.
        if ($builder->hasExtension('asset_mapper')) {
            $container->extension('asset_mapper', ['paths' => [
                self::ASSETS.'/src' => '@phil/editorial-calendar-bundle',
                self::ASSETS.'/styles' => 'phil-editorial-calendar',
            ]]);
        }
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{enabled: bool, entity_manager: string, layout: string, time_zone: ?string, first_day: int, max_entries: int, per_page: int, review: array{minimum_spacing: int, maximum_gap: ?int}, publisher: ?string, max_attempts: int, transitions: ?string, contents: ?string, authors: ?string, access: ?string, feed: array{domain: ?string, name: string}} $config */
        $builder->setParameter('phil_editorial_calendar.enabled', $config['enabled']);

        // The tables stay mapped when the bundle is off: a migration written then would take the collation of the keys back.
        $builder->register(BinaryKeysListener::class, BinaryKeysListener::class)->addTag('doctrine.event_listener', ['event' => 'loadClassMetadata']);

        if ($config['enabled']) {
            EditorialCalendarServices::register($builder, $config);
        }
    }

    private static function isDomain(mixed $domain): bool
    {
        if (!\is_string($domain)) {
            return false;
        }

        try {
            new ICalendarWriter($domain);

            return true;
        } catch (InvalidItem) {
            return false;
        }
    }
}
