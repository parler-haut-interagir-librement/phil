<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay\Tests\Unit;

use Phil\CurrencyDisplay\BankOfCanadaRateSource;
use Phil\CurrencyDisplay\DailyCachedRateSource;
use Phil\CurrencyDisplay\EuropeanCentralBankHistoryRateSource;
use Phil\CurrencyDisplay\EuropeanCentralBankRateSource;
use Phil\CurrencyDisplay\ExchangeRates;
use Phil\CurrencyDisplay\Http\CurrencyChoiceController;
use Phil\CurrencyDisplay\IndicativePriceFormatter;
use Phil\CurrencyDisplay\IndicativePricing;
use Phil\CurrencyDisplay\PhilCurrencyDisplayBundle;
use Phil\CurrencyDisplay\ReferenceRates;
use Phil\CurrencyDisplay\ReferenceRateSource;
use Phil\CurrencyDisplay\Twig\CurrencyDisplayExtension;
use Phil\CurrencyDisplay\Twig\CurrencyDisplayRuntime;
use Phil\CurrencyDisplay\VisitorCurrency;
use Phil\Money\Currency;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilCurrencyDisplayBundle::class)]
final class PhilCurrencyDisplayBundleTest extends TestCase
{
    public function testTheAlias(): void
    {
        self::assertSame('phil_currency_display', $this->extension()->getAlias());
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([]);

        self::assertTrue($container->getParameter('phil_currency_display.enabled'));

        $bank = $container->getDefinition('phil_currency_display.bank');
        self::assertSame(BankOfCanadaRateSource::class, $bank->getClass());
        self::assertEquals([new Reference('http_client')], $bank->getArguments());

        self::assertEquals(
            [new Reference('phil_currency_display.bank'), new Reference('cache.app'), new Reference('phil_currency_display.clock'), 'bank_of_canada'],
            $container->getDefinition(DailyCachedRateSource::class)->getArguments(),
        );
        self::assertSame(DailyCachedRateSource::class, (string) $container->getAlias(ReferenceRateSource::class));
        self::assertEquals([new Reference(ReferenceRateSource::class)], $container->getDefinition(ReferenceRates::class)->getArguments());
        self::assertSame(['CAD', 'USD', 'EUR'], $this->offered($container));
        self::assertSame(['phil_currency', 'phil_currency'], [
            $container->getDefinition(CurrencyDisplayRuntime::class)->getArgument(5),
            $container->getDefinition(CurrencyChoiceController::class)->getArgument(1),
        ]);
    }

    public function testTheServices(): void
    {
        $container = $this->load([['cache_pool' => 'cache.rates', 'http_client' => 'bank.client', 'cookie' => 'shop-currency']]);

        self::assertEquals([new Reference('bank.client')], $container->getDefinition('phil_currency_display.bank')->getArguments());
        self::assertEquals(new Reference('cache.rates'), $container->getDefinition(DailyCachedRateSource::class)->getArgument(1));

        $clock = $container->getDefinition('phil_currency_display.clock');
        self::assertNotNull($clock->getFactory());

        $exchangeRates = $container->getAlias(ExchangeRates::class);
        self::assertSame(ReferenceRates::class, (string) $exchangeRates);
        self::assertTrue($exchangeRates->isPublic());

        $pricing = $container->getDefinition(IndicativePricing::class);
        self::assertTrue($pricing->isPublic());
        self::assertEquals([new Reference(ExchangeRates::class), new Reference('phil_currency_display.clock')], $pricing->getArguments());

        self::assertTrue($container->getDefinition(VisitorCurrency::class)->isPublic());
        self::assertTrue($container->getDefinition(IndicativePriceFormatter::class)->isPublic());

        $runtime = $container->getDefinition(CurrencyDisplayRuntime::class);
        self::assertTrue($runtime->hasTag('twig.runtime'));
        self::assertEquals([
            new Reference(IndicativePricing::class),
            new Reference(IndicativePriceFormatter::class),
            new Reference(VisitorCurrency::class),
            new Reference('request_stack'),
            new Reference('translator'),
            'shop-currency',
        ], $runtime->getArguments());
        self::assertTrue($container->getDefinition(CurrencyDisplayExtension::class)->hasTag('twig.extension'));

        $controller = $container->getDefinition(CurrencyChoiceController::class);
        self::assertTrue($controller->isPublic());
        self::assertTrue($controller->hasTag('controller.service_arguments'));
        self::assertEquals([new Reference(VisitorCurrency::class), 'shop-currency'], $controller->getArguments());
    }

    /**
     * @return iterable<string, array{string, class-string}>
     */
    public static function sources(): iterable
    {
        yield 'the Bank of Canada' => ['bank_of_canada', BankOfCanadaRateSource::class];
        yield 'the European Central Bank' => ['european_central_bank', EuropeanCentralBankRateSource::class];
        yield 'the history of the European Central Bank' => ['european_central_bank_history', EuropeanCentralBankHistoryRateSource::class];
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('sources')]
    public function testEachBankIsASource(string $source, string $class): void
    {
        $container = $this->load([['source' => $source]]);

        self::assertSame($class, $container->getDefinition('phil_currency_display.bank')->getClass());
        self::assertSame($source, $container->getDefinition(DailyCachedRateSource::class)->getArgument(3));
    }

    public function testAServiceOfTheApplicationReplacesTheBank(): void
    {
        $container = $this->load([['source' => 'european_central_bank', 'source_service' => 'app.fixed_rates']]);

        self::assertFalse($container->hasDefinition('phil_currency_display.bank'));
        self::assertSame('app.fixed_rates', (string) $container->getAlias('phil_currency_display.bank'));
        self::assertSame('app.fixed_rates', $container->getDefinition(DailyCachedRateSource::class)->getArgument(3));
    }

    public function testAnOfferedCurrencyIsListedOnce(): void
    {
        $container = $this->load([['offered' => ['EUR', 'EUR', 'CAD']]]);

        self::assertSame(['EUR', 'CAD'], $this->offered($container));
        self::assertSame([0, 1], array_keys($container->getDefinition(VisitorCurrency::class)->getArguments()));
    }

    public function testTheBundleCanBeDisabled(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_currency_display.enabled'));
        self::assertFalse($container->hasDefinition(IndicativePricing::class));
        self::assertFalse($container->hasDefinition(CurrencyDisplayRuntime::class));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function badConfigurations(): iterable
    {
        yield 'source' => [['source' => 'fed'], 'The value "fed" is not allowed for path "phil_currency_display.source"'];
        yield 'no currency' => [['offered' => []], 'The path "phil_currency_display.offered" should have at least 1 element(s) defined.'];
        yield 'unknown currency' => [['offered' => ['CAD', 'XYZ']], 'Every offered currency is an ISO 4217 code the CLDR data knows; ["CAD","XYZ"] holds another.'];
        yield 'currency not text' => [['offered' => ['CAD', 1]], 'Every offered currency is an ISO 4217 code the CLDR data knows'];
        yield 'cache pool' => [['cache_pool' => ''], 'The path "phil_currency_display.cache_pool" cannot contain an empty value'];
        yield 'http client' => [['http_client' => ''], 'The path "phil_currency_display.http_client" cannot contain an empty value'];
        yield 'cookie' => [['cookie' => 'a b'], 'A cookie name is 1 to 64 letters, digits, "_" or "-"; "a b" is not.'];
        yield 'empty cookie' => [['cookie' => ''], 'A cookie name is 1 to 64 letters'];
        yield 'cookie too long' => [['cookie' => str_repeat('a', 65)], 'A cookie name is 1 to 64 letters'];
        yield 'cookie not text' => [['cookie' => 12], 'A cookie name is 1 to 64 letters'];
        yield 'cookie with a line break' => [['cookie' => "a\n"], 'A cookie name is 1 to 64 letters'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('badConfigurations')]
    public function testABadConfigurationStopsTheContainer(array $config, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->load([$config]);
    }

    public function testTheLongestCookieName(): void
    {
        self::assertSame(str_repeat('a', 64), $this->load([['cookie' => str_repeat('a', 64)]])->getDefinition(CurrencyChoiceController::class)->getArgument(1));
    }

    /**
     * @return list<string>
     */
    private function offered(ContainerBuilder $container): array
    {
        return array_values(array_map(static function (mixed $currency): string {
            self::assertInstanceOf(Definition::class, $currency);
            self::assertSame(Currency::class, $currency->getClass());
            self::assertSame([Currency::class, 'of'], $currency->getFactory());
            $code = $currency->getArgument(0);
            self::assertIsString($code);

            return $code;
        }, $container->getDefinition(VisitorCurrency::class)->getArguments()));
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
        $extension = new PhilCurrencyDisplayBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
