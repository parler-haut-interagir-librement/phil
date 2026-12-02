<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Tests\Functional\App;

use Override;
use Psr\EventDispatcher\EventDispatcherInterface as PsrEventDispatcherInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * An application as small as the bundle needs: FrameworkBundle with a cache pool, DoctrineBundle on SQLite, TwigBundle,
 * a localized glossary page and an article page that links its terms.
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
        return sys_get_temp_dir().'/phil-glossary-bundle-test/'.hash('xxh128', __DIR__).'/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/phil-glossary-bundle-test/'.hash('xxh128', __DIR__).'/log';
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
            'enabled_locales' => ['en', 'fr'],
            'cache' => ['app' => 'cache.adapter.array'],
        ]);
        $container->extension('doctrine', ['dbal' => ['url' => 'sqlite:///:memory:'], 'orm' => []]);
        $container->extension('twig', ['strict_variables' => true]);
        $container->extension('phil_glossary', [
            'table_prefix' => 'app_glossary',
            'page' => ['route' => 'glossary', 'locale_parameter' => '_locale'],
        ]);

        $services = $container->services();
        $services->set('logger', NullLogger::class);
        $services->set(GlossaryPage::class)->args([new Reference('twig')])->tag('controller.service_arguments')->public();
        $services->set(ArticlePage::class)->args([new Reference('twig')])->tag('controller.service_arguments')->public();

        // An application requires FrameworkBundle, and with it the event dispatcher, in production; installed on its
        // own, the bundle has them in development only, which the container takes as absent.
        $services->set('event_dispatcher', EventDispatcher::class)->public()->tag('event_dispatcher.dispatcher', ['name' => 'event_dispatcher']);
        $services->alias(EventDispatcherInterface::class, 'event_dispatcher');
        $services->alias(PsrEventDispatcherInterface::class, 'event_dispatcher');
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('glossary', '/{_locale}/glossary')->controller(GlossaryPage::class)->requirements(['_locale' => 'en|fr']);
        $routes->add('article', '/{_locale}/article')->controller(ArticlePage::class)->requirements(['_locale' => 'en|fr']);
    }
}
