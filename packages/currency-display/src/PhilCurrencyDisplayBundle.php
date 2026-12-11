<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay;

use Override;
use Phil\CurrencyDisplay\Http\CurrencyChoiceController;
use Phil\CurrencyDisplay\Twig\CurrencyDisplayExtension;
use Phil\CurrencyDisplay\Twig\CurrencyDisplayRuntime;
use Phil\Money\Currency;
use Phil\Money\Exception\UnknownCurrency;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * The indicative price in a Symfony application: the rates of a central bank cached for the day, the Twig filter
 * `indicative_price` that words the price in the visitor's currency, and the currency menu whose choice a cookie keeps.
 *
 * ```yaml
 * phil_currency_display:
 *     source: bank_of_canada        # european_central_bank, european_central_bank_history
 *     offered: [CAD, USD, EUR]
 * ```
 */
final class PhilCurrencyDisplayBundle extends AbstractBundle
{
    public const array SOURCES = ['bank_of_canada', 'european_central_bank', 'european_central_bank_history'];

    private const array SOURCE_CLASSES = [
        'bank_of_canada' => BankOfCanadaRateSource::class,
        'european_central_bank' => EuropeanCentralBankRateSource::class,
        'european_central_bank_history' => EuropeanCentralBankHistoryRateSource::class,
    ];

    #[Override]
    protected string $extensionAlias = 'phil_currency_display';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')
                    ->info("Registers the bundle's services.")
                    ->defaultTrue()
                ->end()
                ->enumNode('source')
                    ->info('The central bank the rates come from.')
                    ->values(self::SOURCES)
                    ->defaultValue('bank_of_canada')
                ->end()
                ->scalarNode('source_service')
                    ->info('A service of the application implementing ReferenceRateSource, such as a FixedRateSource, in place of the bank.')
                    ->defaultNull()
                ->end()
                ->arrayNode('offered')
                    ->info('The ISO 4217 codes of the currencies the visitor may pick, the first one shown when nothing is known of them.')
                    ->scalarPrototype()->end()
                    ->defaultValue(['CAD', 'USD', 'EUR'])
                    ->requiresAtLeastOneElement()
                    ->validate()->ifTrue(static fn (array $codes): bool => [] !== array_filter($codes, self::isUnknown(...)))->thenInvalid('Every offered currency is an ISO 4217 code the CLDR data knows; %s holds another.')->end()
                ->end()
                ->scalarNode('cache_pool')
                    ->info('The cache pool that keeps the answers of the source for the day.')
                    ->cannotBeEmpty()
                    ->defaultValue('cache.app')
                ->end()
                ->scalarNode('http_client')
                    ->info('The HTTP client that asks the bank.')
                    ->cannotBeEmpty()
                    ->defaultValue('http_client')
                ->end()
                ->scalarNode('cookie')
                    ->info("The name of the cookie that keeps the visitor's choice.")
                    ->defaultValue(CurrencyChoiceController::DEFAULT_COOKIE)
                    ->validate()->ifTrue(static fn (mixed $name): bool => !\is_string($name) || 1 !== preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $name))->thenInvalid('A cookie name is 1 to 64 letters, digits, "_" or "-"; %s is not.')->end()
                ->end()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{enabled: bool, source: value-of<self::SOURCES>, source_service: ?string, offered: list<string>, cache_pool: string, http_client: string, cookie: string} $config */
        $builder->setParameter('phil_currency_display.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $services = $container->services();

        $services->set('phil_currency_display.clock', Clock::class)->factory(Clock::get(...));

        if (null === $config['source_service']) {
            $services->set('phil_currency_display.bank', self::SOURCE_CLASSES[$config['source']])
                ->args([new Reference($config['http_client'])]);
        } else {
            $services->alias('phil_currency_display.bank', $config['source_service']);
        }

        $services->set(DailyCachedRateSource::class)->args([
            new Reference('phil_currency_display.bank'),
            new Reference($config['cache_pool']),
            new Reference('phil_currency_display.clock'),
            $config['source_service'] ?? $config['source'],
        ]);
        $services->alias(ReferenceRateSource::class, DailyCachedRateSource::class);

        $services->set(ReferenceRates::class)->args([new Reference(ReferenceRateSource::class)]);
        $services->alias(ExchangeRates::class, ReferenceRates::class)->public();

        $services->set(IndicativePricing::class)
            ->args([new Reference(ExchangeRates::class), new Reference('phil_currency_display.clock')])
            ->public();

        $services->set(VisitorCurrency::class)
            ->args(array_map(
                static fn (string $code): Definition => new Definition(Currency::class, [$code])->setFactory([Currency::class, 'of']),
                array_values(array_unique($config['offered'])),
            ))
            ->public();

        $services->set(IndicativePriceFormatter::class)->public();

        $services->set(CurrencyDisplayRuntime::class)
            ->args([
                new Reference(IndicativePricing::class),
                new Reference(IndicativePriceFormatter::class),
                new Reference(VisitorCurrency::class),
                new Reference('request_stack'),
                new Reference('translator'),
                $config['cookie'],
            ])
            ->tag('twig.runtime');
        $services->set(CurrencyDisplayExtension::class)->tag('twig.extension');

        $services->set(CurrencyChoiceController::class)
            ->args([new Reference(VisitorCurrency::class), $config['cookie']])
            ->tag('controller.service_arguments')
            ->public();
    }

    private static function isUnknown(mixed $code): bool
    {
        try {
            Currency::of(\is_string($code) ? $code : '');

            return false;
        } catch (UnknownCurrency) {
            return true;
        }
    }
}
