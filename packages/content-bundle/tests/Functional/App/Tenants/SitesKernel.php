<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Tests\Functional\App\Tenants;

use Override;
use Phil\ContentBundle\Application\Content\ContentRootFactory;
use Phil\ContentBundle\Infrastructure\Http\ContentController;
use Phil\ContentBundle\Tests\Functional\App\Tenants\Entity\SharedPage;
use Phil\ContentBundle\Tests\Functional\App\Tenants\Entity\SiteHome;
use Phil\ContentBundle\Tests\Functional\App\Tenants\Entity\SitePage;
use Phil\ContentBundle\Tests\Functional\App\TestKernel;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * Two sites of one application, `acme` on `acme.test` and `globex` on `globex.test`, on one database: each has its own
 * pages and its own home page, and both show the shared pages. The environment `unfiltered` does without the Doctrine
 * filter of `phil/tenancy-bundle`.
 */
final class SitesKernel extends Kernel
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
        return sys_get_temp_dir().'/phil-content-bundle-sites-test/'.hash('xxh128', __DIR__.TestKernel::databaseUrl()).'/'.$this->environment;
    }

    #[Override]
    public function getLogDir(): string
    {
        return $this->getCacheDir().'/log';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
        ]);
        $container->extension('doctrine', [
            'dbal' => ['url' => TestKernel::databaseUrl()],
            'orm' => ['mappings' => ['Sites' => ['type' => 'attribute', 'is_bundle' => false, 'dir' => __DIR__.'/Entity', 'prefix' => 'Phil\ContentBundle\Tests\Functional\App\Tenants\Entity']]],
        ]);
        $container->extension('twig', ['default_path' => \dirname(__DIR__).'/templates', 'strict_variables' => true]);
        $container->extension('phil_tenancy', [
            'doctrine_filter' => 'unfiltered' !== $this->environment,
            'hosts' => ['acme.test' => 'acme', 'globex.test' => 'globex'],
        ]);
        $container->extension('phil_content', [
            'locales' => ['fr' => [], 'en' => []],
            'roots' => [SitePage::class, SiteHome::class, SharedPage::class],
            'singles' => ['site_home'],
            'routes' => ['site_page' => 'site_page_show', 'shared_page' => 'shared_page_show'],
            'default_template' => 'page.html.twig',
        ]);
        $services = $container->services();
        $services->set('logger', NullLogger::class);
        $services->set(SiteRoots::class)->autowire();
        $services->alias(ContentRootFactory::class, SiteRoots::class);
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('shared_page_show', '/{_locale}/shared/{slug}')->controller(ContentController::class);
        $routes->add('site_page_show', '/{_locale}/{slug}')->controller(ContentController::class);
    }
}
