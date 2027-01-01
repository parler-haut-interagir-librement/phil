<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle;

use DateInvalidTimeZoneException;
use DateTimeZone;
use Override;
use Phil\EquipmentRental\DayCount;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\RentalTables;
use Phil\EquipmentRentalBundle\Infrastructure\DependencyInjection\RentalPass;
use Phil\EquipmentRentalBundle\Infrastructure\DependencyInjection\RentalServices;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/**
 * `phil/equipment-rental` in Symfony: the rentals in nine tables beside those of `phil/stockroom-bundle`, locked with
 * its items, and the pages of a rental counter.
 *
 * ```yaml
 * phil_equipment_rental:
 *     timezone: America/Toronto
 *     hold_minutes: 30
 *     renters: App\Rental\Renters
 * ```
 */
final class PhilEquipmentRentalBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_equipment_rental';

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        // Before the passes that read the tags of the listeners, the commands and the Twig extensions.
        $container->addCompilerPass(new RentalPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 100);
    }

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('table_prefix')
                    ->info('The prefix of the nine table names: 1 to 40 lowercase letters, digits or "_", not starting with a digit. The tables are on the connection of phil_stockroom.')
                    ->defaultValue(RentalTables::DEFAULT_PREFIX)
                    ->cannotBeEmpty()
                    ->validate()
                        ->ifTrue(static fn (mixed $prefix): bool => !\is_string($prefix) || 1 !== preg_match(RentalTables::PREFIX_PATTERN, $prefix))
                        ->thenInvalid('The table prefix is 1 to 40 lowercase letters, digits or "_", not starting with a digit, not %s.')
                    ->end()
                ->end()
                ->scalarNode('timezone')
                    ->info('The time zone of the counter: its hours, its calendar and the dates of its pages.')
                    ->defaultValue('UTC')
                    ->cannotBeEmpty()
                    ->validate()
                        ->ifTrue(static fn (mixed $timezone): bool => !\is_string($timezone) || !self::isTimezone($timezone))
                        ->thenInvalid('%s is not a time zone.')
                    ->end()
                ->end()
                ->scalarNode('counter_hours')->info('The service of the hours of the counter, a Phil\Reservation\Contract\Availability; always open when null.')->defaultNull()->end()
                ->integerNode('hold_minutes')->info('How long a hold keeps its pieces, in minutes.')->defaultValue(30)->min(1)->max(10_080)->end()
                ->integerNode('step')
                    ->info('The minutes between two starts proposed.')
                    ->defaultValue(60)
                    ->min(30)
                    ->max(1440)
                    ->validate()
                        ->ifTrue(static fn (int $step): bool => 0 !== 1440 % $step)
                        ->thenInvalid('The step goes a whole number of times in a day, unlike %s minutes.')
                    ->end()
                ->end()
                ->enumNode('day_count')
                    ->info('How the days billed are counted: "calendar", each day touched; "twenty_four_hours", each 24 hours started.')
                    ->values(array_column(DayCount::cases(), 'value'))
                    ->defaultValue(DayCount::Calendar->value)
                ->end()
                ->scalarNode('deposit_holder')->info('The service that holds the deposits with a payment provider, a Phil\EquipmentRental\Contract\DepositHolder; deposits written down by hand when null.')->defaultNull()->end()
                ->scalarNode('renters')->info('The service that says who the renters are, a Phil\EquipmentRentalBundle\Application\Contract\Renters; no page "My rentals" when null.')->defaultNull()->end()
                ->integerNode('keep_days')->info('The days a rental is kept once closed and settled, before phil:equipment-rental:forget removes it.')->defaultValue(365)->min(30)->max(36_500)->end()
                ->arrayNode('roles')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('counter')->info('The role of the counter.')->defaultValue('ROLE_RENTAL_COUNTER')->cannotBeEmpty()->end()
                        ->scalarNode('admin')->info('The role of the pages of the equipment and the kits.')->defaultValue('ROLE_RENTAL_ADMIN')->cannotBeEmpty()->end()
                    ->end()
                ->end()
                ->arrayNode('pages')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('layout')->info('The layout the pages extend, which defines the blocks "title" and "content".')->defaultValue('@PhilEquipmentRental/layout.html.twig')->cannotBeEmpty()->end()
                        ->integerNode('per_page')->info('The lines a page of a list shows.')->defaultValue(25)->min(1)->max(100)->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{table_prefix: string, timezone: string, counter_hours: ?string, hold_minutes: int, step: int, day_count: string, deposit_holder: ?string, renters: ?string, keep_days: int, roles: array{counter: string, admin: string}, pages: array{layout: string, per_page: int}} $config */
        RentalServices::register($builder, $config);
    }

    private static function isTimezone(string $timezone): bool
    {
        try {
            new DateTimeZone($timezone);
        } catch (DateInvalidTimeZoneException) {
            return false;
        }

        return true;
    }
}
