<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay\Tests\Functional\App;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Phil\CurrencyDisplay\BankOfCanadaRateSource;
use Phil\CurrencyDisplay\ExchangeRate;
use Phil\CurrencyDisplay\FixedRateSource;
use Phil\CurrencyDisplay\ReferenceQuotes;
use Phil\Money\Currency;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * An application as small as the indicative prices need: FrameworkBundle with its translator, TwigBundle, the Bank of
 * Canada's rates of a fixed day, a product page in English under /product and in French under /fr/produit, and the
 * menu's answer under /currency.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    #[Override]
    public function getProjectDir(): string
    {
        return __DIR__;
    }

    #[Override]
    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/phil-currency-display-test/'.hash('xxh128', __DIR__).'/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/phil-currency-display-test/'.hash('xxh128', __DIR__).'/log';
    }

    public static function fixedRates(): FixedRateSource
    {
        $day = new DateTimeImmutable('2026-12-08', new DateTimeZone('UTC'));
        $cad = Currency::of('CAD');

        return new FixedRateSource(new ReferenceQuotes(
            $cad,
            $day,
            BankOfCanadaRateSource::SOURCE,
            ExchangeRate::ofDecimal($cad, Currency::of('USD'), '0.7510', $day, BankOfCanadaRateSource::SOURCE),
            ExchangeRate::ofDecimal($cad, Currency::of('EUR'), '0.6844', $day, BankOfCanadaRateSource::SOURCE),
        ));
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'default_locale' => 'en',
            'translator' => ['default_path' => '%kernel.project_dir%/translations', 'fallbacks' => ['en']],
            'cache' => ['app' => 'cache.adapter.array'],
        ]);
        $container->extension('twig', ['strict_variables' => true, 'default_path' => '%kernel.project_dir%/templates']);
        $container->extension('phil_currency_display', ['source_service' => 'test.fixed_rates', 'cookie' => 'shop_currency']);

        $services = $container->services();
        $services->set('logger', NullLogger::class);
        // Installed alone, the package has symfony/event-dispatcher in require-dev only, which the ServicesBundle of
        // Symfony 8.2 reads as missing: it then drops the dispatcher HttpKernel needs.
        $services->set('event_dispatcher', EventDispatcher::class)
            ->public()
            ->tag('event_dispatcher.dispatcher', ['name' => 'event_dispatcher']);
        $services->set('test.fixed_rates', FixedRateSource::class)->factory([self::class, 'fixedRates']);
        $services->set(ProductController::class)->args([new Reference('twig')])->public()->tag('controller.service_arguments');
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('product', '/product')->controller(ProductController::class);
        $routes->add('fr_product', '/fr/produit')->controller(ProductController::class)->defaults(['_locale' => 'fr']);
        $routes->import('@PhilCurrencyDisplayBundle/config/routes.php')->prefix('/currency', false);
    }
}
