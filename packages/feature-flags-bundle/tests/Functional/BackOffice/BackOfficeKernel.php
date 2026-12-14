<?php

declare(strict_types=1);

namespace Phil\FeatureFlagsBundle\Tests\Functional\BackOffice;

use Override;
use Phil\FeatureFlagsBundle\PhilFeatureFlagsBundle;
use Phil\FeatureFlagsBundle\Tests\Functional\App\HeaderActorProvider;
use Phil\FeatureFlagsBundle\Tests\Unit\Fixture\ListAuthorizer;
use Phil\FeatureFlagsBundle\Tests\Unit\Fixture\RecordingAuditor;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * An EasyAdmin back office as small as the admin screens need: FrameworkBundle, SecurityBundle with an open firewall,
 * TwigBundle with the Twig components and extras EasyAdmin's layout uses, DoctrineBundle on an SQLite file for the
 * database store, EasyAdmin with the dashboard `Dashboard` under `/admin`, and the bundle with its admin on. The
 * bundle's own routes are not imported. The operator comes from `X-Operator`, and only `operator` may change a flag.
 */
final class BackOfficeKernel extends Kernel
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
        return sys_get_temp_dir().'/phil-feature-flags-bundle-test/'.hash('xxh128', __DIR__).'/cache';
    }

    #[Override]
    public function getShareDir(): string
    {
        return sys_get_temp_dir().'/phil-feature-flags-bundle-test/'.hash('xxh128', __DIR__).'/share';
    }

    #[Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/phil-feature-flags-bundle-test/'.hash('xxh128', __DIR__).'/log';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'a test secret of sixteen bytes',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'translator' => ['fallbacks' => ['en']],
            'default_locale' => 'en',
        ]);
        $container->extension('security', [
            'firewalls' => ['main' => ['security' => false]],
        ]);
        $container->extension('twig', ['strict_variables' => true]);
        $container->extension('twig_component', ['anonymous_template_directory' => 'components']);
        $container->extension('doctrine', ['dbal' => ['url' => 'sqlite:///%kernel.cache_dir%/flags.sqlite'], 'orm' => []]);

        $services = $container->services();
        $services->set('logger', NullLogger::class);
        $services->set(HeaderActorProvider::class)->args([service('request_stack')]);
        $services->set(ListAuthorizer::class)->args([['operator']]);
        $services->set(RecordingAuditor::class)->public();
        $services->set(Dashboard::class)->autowire()->autoconfigure();

        $container->extension('phil_feature_flags', [
            'context_resolver' => PhilFeatureFlagsBundle::ANONYMOUS_CONTEXT_RESOLVER,
            'doctrine' => true,
            'toggle' => ['authorizer' => ListAuthorizer::class, 'auditor' => RecordingAuditor::class],
            'admin' => ['actor_provider' => HeaderActorProvider::class],
            'flags' => [
                'new-checkout' => ['active' => false, 'description' => 'The one-page checkout.'],
            ],
        ]);
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('.', 'easyadmin.routes');
    }
}
