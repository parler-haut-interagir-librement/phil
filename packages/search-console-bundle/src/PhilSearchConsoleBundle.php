<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle;

use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Override;
use Phil\ReportingBundle\Application\Contract\MetricSource;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\SafeHttpClient;
use Phil\SearchConsole\Auth\GoogleTokens;
use Phil\SearchConsole\Auth\RefreshToken;
use Phil\SearchConsole\Auth\ServiceAccount;
use Phil\SearchConsole\Exception\InvalidQuery;
use Phil\SearchConsole\Property;
use Phil\SearchConsole\SearchConsoleClient;
use Phil\SearchConsole\SearchType;
use Phil\SearchConsoleBundle\Application\DailyCopy;
use Phil\SearchConsoleBundle\Application\Properties;
use Phil\SearchConsoleBundle\Domain\Contract\FigureStoreInterface;
use Phil\SearchConsoleBundle\Domain\Measure;
use Phil\SearchConsoleBundle\Domain\ValueObject\PropertySettings;
use Phil\SearchConsoleBundle\Infrastructure\Console\CopyCommand;
use Phil\SearchConsoleBundle\Infrastructure\Doctrine\DbalFigureStore;
use Phil\SearchConsoleBundle\Infrastructure\Doctrine\FigureSchemaListener;
use Phil\SearchConsoleBundle\Infrastructure\Memory\InMemoryFigureStore;
use Phil\SearchConsoleBundle\Infrastructure\Messenger\CopySearchConsoleHandler;
use Phil\SearchConsoleBundle\Infrastructure\Reporting\SearchConsoleMetric;
use Phil\SearchConsoleBundle\Infrastructure\Reporting\SearchConsoleSeries;
use Phil\SearchConsoleBundle\Infrastructure\Scheduler\CopyScheduleProvider;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\Argument\ServiceLocatorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * Symfony integration of phil/search-console: the credentials of each property, a daily copy of its figures into
 * the application's database, run by Symfony Scheduler or from the command line, and widgets for the dashboards of
 * phil/reporting-bundle.
 *
 * ```yaml
 * phil_search_console:
 *     properties:
 *         site:
 *             site_url: 'sc-domain:example.com'
 *             service_account:
 *                 key: '%env(file:SEARCH_CONSOLE_KEY_FILE)%'
 * ```
 *
 * @phpstan-type PropertyConfig array{site_url: string, service_account: array{key: ?string, subject: ?string}, refresh_token: array{client_id: ?string, client_secret: ?string, refresh_token: ?string}, token_provider: ?string, search_types: list<string>, dimensions: list<string>, initial_days: int, max_rows: int, schedule: array{enabled: bool, every: string, from: string}, widgets: bool}
 * @phpstan-type Config array{enabled: bool, store: string, connection: string, http_client: ?string, clock: ?string, properties: array<string, PropertyConfig>}
 */
final class PhilSearchConsoleBundle extends AbstractBundle
{
    /** The tag of phil/reporting-bundle a metric source carries, with the key it is found by. */
    public const string METRIC_SOURCE_TAG = 'phil_reporting.metric_source';

    /** The tag of phil/reporting-bundle a series source carries, with the key it is found by. */
    public const string SERIES_SOURCE_TAG = 'phil_reporting.series_source';

    #[Override]
    protected string $extensionAlias = 'phil_search_console';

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
                    ->info('Where the copied figures are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('connection')
                    ->info('The Doctrine DBAL connection of the tables.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->scalarNode('http_client')
                    ->info('The service of the Symfony HTTP client the requests go through, behind phil/safe-http; null for a client of its own.')
                    ->defaultNull()
                ->end()
                ->scalarNode('clock')
                    ->info('The service of the PSR-20 clock that says what yesterday is; null for the clock of Symfony.')
                    ->defaultNull()
                ->end()
                ->arrayNode('properties')
                    ->info('The properties copied, by a name of lowercase letters, digits and underscores.')
                    ->useAttributeAsKey('name')
                    ->validate()
                        ->ifTrue(static fn (array $properties): bool => [] !== array_filter(array_keys($properties), static fn (int|string $name): bool => 1 !== preg_match(PropertySettings::NAME, (string) $name)))
                        ->thenInvalid('A property name is 1 to 64 lowercase letters, digits or underscores, starting with a letter: %s.')
                    ->end()
                    ->arrayPrototype()
                        ->validate()
                            ->ifTrue(static fn (array $property): bool => !self::hasOneCredential($property))
                            ->thenInvalid('A property has one of "service_account" with its key, "refresh_token" with its three values, or "token_provider": %s.')
                        ->end()
                        ->children()
                            ->scalarNode('site_url')
                                ->info('The property as Search Console names it: "sc-domain:example.com", or an address prefix such as "https://example.com/".')
                                ->isRequired()
                                ->validate()
                                    ->ifTrue(static fn (mixed $siteUrl): bool => !self::isProperty($siteUrl))
                                    ->thenInvalid('The site URL is "sc-domain:" and a domain, or an address prefix ending with "/": %s.')
                                ->end()
                            ->end()
                            ->arrayNode('service_account')
                                ->info('A Google Cloud service account the site owner added as a user of the property.')
                                ->addDefaultsIfNotSet()
                                ->children()
                                    ->scalarNode('key')->info('The JSON key Google gave for the account: an environment variable or a secret, never the configuration itself.')->defaultNull()->end()
                                    ->scalarNode('subject')->info('The address of a Google Workspace user the account acts as, by domain-wide delegation.')->defaultNull()->end()
                                ->end()
                            ->end()
                            ->arrayNode('refresh_token')
                                ->info("A person's consent, kept as the refresh token Google gave the application's OAuth client.")
                                ->addDefaultsIfNotSet()
                                ->children()
                                    ->scalarNode('client_id')->defaultNull()->end()
                                    ->scalarNode('client_secret')->defaultNull()->end()
                                    ->scalarNode('refresh_token')->defaultNull()->end()
                                ->end()
                            ->end()
                            ->scalarNode('token_provider')
                                ->info("The service of phil/search-console's AccessTokenProviderInterface that gives the access tokens: for consents the application stores itself.")
                                ->defaultNull()
                            ->end()
                            ->arrayNode('search_types')
                                ->info('The types of search copied.')
                                ->defaultValue(['web'])
                                ->requiresAtLeastOneElement()
                                ->enumPrototype()->values(array_map(static fn (SearchType $type): string => $type->value, SearchType::cases()))->end()
                            ->end()
                            ->arrayNode('dimensions')
                                ->info('The dimensions of the detailed rows, beside the day; none keeps the totals of each day only.')
                                ->defaultValue(['query', 'page'])
                                ->enumPrototype()->values(['query', 'page', 'country', 'device', 'searchAppearance'])->end()
                            ->end()
                            ->integerNode('initial_days')
                                ->info('The days the first copy reads back, up to yesterday.')
                                ->defaultValue(30)
                                ->min(1)
                                ->max(PropertySettings::MAX_INITIAL_DAYS)
                            ->end()
                            ->integerNode('max_rows')
                                ->info('The detailed rows a copy keeps at most, the most clicked first.')
                                ->defaultValue(50_000)
                                ->min(1)
                                ->max(PropertySettings::MAX_ROWS)
                            ->end()
                            ->arrayNode('schedule')
                                ->info('When Symfony Scheduler copies the property, in the schedule "phil_search_console".')
                                ->canBeDisabled()
                                ->children()
                                    ->scalarNode('every')->info('How often, as RecurringMessage::every() reads it.')->cannotBeEmpty()->defaultValue('1 day')->end()
                                    ->scalarNode('from')->info('The first time, as DateTimeImmutable reads it.')->cannotBeEmpty()->defaultValue('06:00 America/Los_Angeles')->end()
                                ->end()
                            ->end()
                            ->booleanNode('widgets')
                                ->info('Registers the metrics and the series of the property with phil/reporting-bundle, when it is installed.')
                                ->defaultTrue()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var Config $config */
        $builder->setParameter('phil_search_console.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $services = $container->services();

        if ('memory' === $config['store']) {
            $services->set(InMemoryFigureStore::class)->tag('kernel.reset', ['method' => 'reset']);
            $services->alias(FigureStoreInterface::class, InMemoryFigureStore::class)->public();
        } else {
            $connection = new Reference(\sprintf('doctrine.dbal.%s_connection', $config['connection']));
            $services->set(DbalFigureStore::class)->args([$connection]);
            $services->alias(FigureStoreInterface::class, DbalFigureStore::class)->public();

            if (class_exists(GenerateSchemaEventArgs::class)) {
                $services->set(FigureSchemaListener::class)
                    ->args([$connection])
                    ->tag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $config['connection']]);
            }
        }

        $httpClient = null === $config['http_client'] ? null : new Reference($config['http_client']);
        $services->set('phil_search_console.http.api', SafeHttpClient::class)
            ->args([$httpClient, new Definition(Limits::class)->setFactory([SearchConsoleClient::class, 'limits'])]);
        $services->set('phil_search_console.http.tokens', SafeHttpClient::class)
            ->args([$httpClient, new Definition(Limits::class)->setFactory([GoogleTokens::class, 'limits'])]);

        if (null === $config['clock']) {
            $services->set('phil_search_console.clock', Clock::class)->factory(Clock::get(...));
        } else {
            $services->alias('phil_search_console.clock', $config['clock']);
        }

        $settings = [];
        $clients = [];
        $schedules = [];
        $store = new Reference(FigureStoreInterface::class);
        $widgets = interface_exists(MetricSource::class);

        foreach ($config['properties'] as $name => $property) {
            $settings[] = new Definition(PropertySettings::class)
                ->setFactory([PropertySettings::class, 'of'])
                ->setArguments([$name, $property['site_url'], $property['search_types'], $property['dimensions'], $property['initial_days'], $property['max_rows']]);
            $services->set('phil_search_console.client.'.$name, SearchConsoleClient::class)
                ->args([new Reference('phil_search_console.http.api'), $this->tokens($property)]);
            $clients[$name] = new Reference('phil_search_console.client.'.$name);

            if ($property['schedule']['enabled']) {
                $schedules[$name] = ['every' => $property['schedule']['every'], 'from' => $property['schedule']['from']];
            }

            if ($widgets && $property['widgets']) {
                $type = SearchType::from(\in_array('web', $property['search_types'], true) ? 'web' : $property['search_types'][0]);

                foreach (Measure::cases() as $measure) {
                    $services->set(\sprintf('phil_search_console.metric.%s.%s', $name, $measure->value), SearchConsoleMetric::class)
                        ->args([$store, $name, $type, $measure])
                        ->tag(self::METRIC_SOURCE_TAG, ['key' => \sprintf('search_console.%s.%s', $name, $measure->value)]);
                }

                $services->set('phil_search_console.series.'.$name, SearchConsoleSeries::class)
                    ->args([$store, $name, $type])
                    ->tag(self::SERIES_SOURCE_TAG, ['key' => 'search_console.'.$name]);
            }
        }

        $services->set(Properties::class)->args([$settings, new ServiceLocatorArgument($clients)])->public();
        $services->set(DailyCopy::class)
            ->args([new Reference(Properties::class), $store, new Reference('phil_search_console.clock')])
            ->public();

        if (class_exists(Command::class)) {
            $services->set(CopyCommand::class)
                ->args([new Reference(Properties::class), new Reference(DailyCopy::class)])
                ->tag('console.command', ['command' => 'phil:search-console:copy']);
        }

        if (class_exists(UnrecoverableMessageHandlingException::class)) {
            $services->set(CopySearchConsoleHandler::class)
                ->args([new Reference(DailyCopy::class)])
                ->tag('messenger.message_handler');

            if ([] !== $schedules && interface_exists(ScheduleProviderInterface::class)) {
                $services->set(CopyScheduleProvider::class)
                    ->args([$schedules])
                    ->tag('scheduler.schedule_provider', ['name' => CopyScheduleProvider::NAME]);
            }
        }
    }

    /**
     * The access tokens of a property: from the application's provider, its service account, or its refresh token.
     *
     * @param PropertyConfig $property
     */
    private function tokens(array $property): Definition|Reference
    {
        if (null !== $property['token_provider']) {
            return new Reference($property['token_provider']);
        }

        if (null !== $property['service_account']['key']) {
            $grant = new Definition(ServiceAccount::class)
                ->setFactory([ServiceAccount::class, 'fromJson'])
                ->setArguments([$property['service_account']['key'], $property['service_account']['subject']]);
        } else {
            $refresh = $property['refresh_token'];
            $grant = new Definition(RefreshToken::class)->setArguments([$refresh['client_id'], $refresh['client_secret'], $refresh['refresh_token']]);
        }

        return new Definition(GoogleTokens::class)->setArguments([new Reference('phil_search_console.http.tokens'), $grant, new Reference('phil_search_console.clock')]);
    }

    /**
     * Whether a property's configuration gives exactly one way of reaching Google: a service account's key, the three
     * values of a refresh token, or a provider.
     *
     * @param array<array-key, mixed> $property
     */
    private static function hasOneCredential(array $property): bool
    {
        /** @var array{service_account: array{key: ?string}, refresh_token: array{client_id: ?string, client_secret: ?string, refresh_token: ?string}, token_provider: ?string} $property */
        $refresh = array_filter($property['refresh_token'], static fn (?string $value): bool => null !== $value);

        if ([] !== $refresh && 3 !== \count($refresh)) {
            return false;
        }

        return 1 === (int) (null !== $property['service_account']['key']) + (int) ([] !== $refresh) + (int) (null !== $property['token_provider']);
    }

    private static function isProperty(mixed $siteUrl): bool
    {
        if (!\is_string($siteUrl)) {
            return false;
        }

        try {
            Property::of($siteUrl);
        } catch (InvalidQuery) {
            return false;
        }

        return true;
    }
}
