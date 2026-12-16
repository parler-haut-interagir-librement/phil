<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle;

use DateTimeZone;
use Override;
use Phil\TimezoneDisplay\FormatStyle;
use Phil\TimezoneDisplay\ReportedTimeZone;
use Phil\TimezoneDisplayBundle\Infrastructure\DependencyInjection\RequirementsPass;
use Phil\TimezoneDisplayBundle\Infrastructure\DependencyInjection\TimezoneDisplayServices;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/**
 * The times of phil/timezone-display in a Symfony application: Twig functions that write a `<time>` element in the
 * visitor's zone, the form that offers the browser's zone to an account without one, the accounts' zones in a Doctrine
 * DBAL table, and the export and the erasure of phil/privacy-bundle.
 *
 * ```yaml
 * phil_timezone_display:
 *     site_time_zone: America/Toronto
 * ```
 */
final class PhilTimezoneDisplayBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_timezone_display';

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new RequirementsPass());
    }

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $styles = array_map(static fn (FormatStyle $style): string => $style->value, FormatStyle::cases());

        $definition->rootNode()
            ->children()
                ->scalarNode('site_time_zone')
                    ->info('The zone of the site, which a time is written in for a visitor whose account has none, as an IANA name.')
                    ->defaultValue('UTC')
                    ->validate()->ifTrue(static fn (mixed $zone): bool => !ReportedTimeZone::parse(\is_string($zone) ? $zone : null) instanceof DateTimeZone)->thenInvalid('The site\'s time zone is an IANA name written as the tz database writes it, such as "America/Toronto"; %s is not.')->end()
                ->end()
                ->enumNode('date_style')->info('How much of the date to write, as Intl.DateTimeFormat names its dateStyle.')->values($styles)->defaultValue(FormatStyle::Medium->value)->end()
                ->enumNode('time_style')->info('How much of the time to write, as Intl.DateTimeFormat names its timeStyle.')->values($styles)->defaultValue(FormatStyle::Short->value)->end()
                ->enumNode('store')
                    ->info('Where the accounts\' zones are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('connection')->info('The Doctrine DBAL connection of the table.')->cannotBeEmpty()->defaultValue('default')->end()
                ->scalarNode('accounts')
                    ->info("The application's service that keeps the accounts' zones, an AccountTimeZoneStoreInterface, in place of the store above; the store above when null.")
                    ->defaultNull()
                ->end()
                ->scalarNode('current_account')
                    ->info('The service that names the account of the request, a CurrentAccountInterface; the identifier of the Symfony user when null.')
                    ->defaultNull()
                ->end()
                ->arrayNode('offer')
                    ->info("Offers the browser's zone to an account without one, by a form that needs the CSRF protection of FrameworkBundle.")
                    ->canBeDisabled()
                ->end()
                ->arrayNode('privacy')
                    ->info('Answers the export and the erasure of phil/privacy-bundle, when installed.')
                    ->canBeDisabled()
                ->end()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{site_time_zone: string, date_style: string, time_style: string, store: string, connection: string, accounts: ?string, current_account: ?string, offer: array{enabled: bool}, privacy: array{enabled: bool}} $config */
        TimezoneDisplayServices::register($builder, $config);
    }
}
