<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Functional\App;

use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use Override;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;

/**
 * An application as small as the bundle needs: FrameworkBundle with a mock session and three cache pools built on
 * `cache.app`, two Flysystem storages in memory, DoctrineBundle on SQLite — or on the server
 * `PHIL_TENANCY_TEST_DATABASE_URL` names —, and the bundle (`config/bundles.php`) configured with two adapters and a
 * selector route. The account's entitlements come from
 * `X-Reachable-Tenants`, or from `X-Account` through a stand-in for the firewall, its remembered choice from
 * `X-Active-Tenant`.
 *
 * The kernel's argument is laid over that `phil_tenancy` configuration, so that a test can boot the same
 * application on another one, or on one the bundle refuses; each configuration compiles a container of its own.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    /**
     * @param array<string, mixed> $configuration laid over the `phil_tenancy` configuration
     * @param ?string              $database      the URL of the database, instead of {@see self::databaseUrl()}
     * @param bool                 $profiler      whether Symfony traces the services for its profiler, the cache pools
     *                                            among them
     * @param string|null          $directory     where the cache and the logs go: out of debug mode, a container is
     *                                            never refreshed, and must not outlive the test
     */
    public function __construct(string $environment = 'test', bool $debug = true, private readonly array $configuration = [], private readonly ?string $database = null, private readonly bool $profiler = false, private readonly ?string $directory = null)
    {
        parent::__construct($environment, $debug);
    }

    public static function databaseUrl(): string
    {
        $url = getenv('PHIL_TENANCY_TEST_DATABASE_URL');

        return \is_string($url) && '' !== $url ? $url : 'sqlite:///%kernel.cache_dir%/tenancy.sqlite';
    }

    #[Override]
    public function getProjectDir(): string
    {
        return __DIR__;
    }

    #[Override]
    public function getCacheDir(): string
    {
        return $this->directory().'/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return $this->directory().'/log';
    }

    /**
     * One container per database and configuration: both are compiled into it.
     */
    private function directory(): string
    {
        return $this->directory ?? sys_get_temp_dir().'/phil-tenancy-bundle-test/'.$this->fingerprint();
    }

    private function fingerprint(): string
    {
        return hash('xxh128', __DIR__.$this->database().json_encode([$this->configuration, $this->profiler], \JSON_THROW_ON_ERROR));
    }

    private function database(): string
    {
        return $this->database ?? self::databaseUrl();
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'profiler' => ['enabled' => $this->profiler],
            'router' => ['utf8' => true],
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            // Two pools built on cache.app, one of them tag-aware, and a pool every tenant shares when
            // phil_tenancy.cache.global_pools lists it; public, so that the tests can read them.
            'cache' => ['pools' => [
                'app.prices' => ['public' => true],
                'app.catalogue' => ['public' => true, 'tags' => true],
                'app.exchange_rates' => ['public' => true],
            ]],
            'messenger' => [
                'transports' => ['async' => 'in-memory://'],
                // TenantMiddleware is on the bus through its #[AsMessageMiddleware], not listed here.
                'routing' => [CountInvoices::class => 'async', RemindCustomers::class => 'async'],
            ],
        ]);

        $container->extension('doctrine', [
            'dbal' => ['url' => $this->database()],
            'orm' => [
                'mappings' => [
                    'App' => [
                        'type' => 'attribute',
                        'is_bundle' => false,
                        'dir' => __DIR__.'/Entity',
                        'prefix' => 'Phil\TenancyBundle\Tests\Functional\App\Entity',
                    ],
                ],
            ],
        ]);

        $services = $container->services();
        $services->defaults()->autowire();

        // The 403 the tests ask for is logged; the default logger would print it.
        $services->set('logger', NullLogger::class);

        $services->set(HeaderActiveTenantStore::class)->public();
        $services->set(HeaderReachableTenants::class);
        $services->set('security.firewall', StandInFirewall::class)->tag('kernel.event_listener', ['event' => 'kernel.request', 'method' => 'onRequest', 'priority' => -20]);
        $services->set(TenancyController::class)->tag('controller.service_arguments')->public();
        $services->set(TenantCommand::class)->tag('console.command')->public();
        $services->set(CountInvoicesHandler::class)->tag('messenger.message_handler')->public();
        $services->set(RemindCustomersHandler::class)->tag('messenger.message_handler');
        $services->set(TallyInvoicesHandler::class)->tag('messenger.message_handler')->public();
        // Two storages in memory: phil_tenancy.storage.filesystems lists the first when a test scopes it.
        $services->set('app.storage', Filesystem::class)->args([inline_service(InMemoryFilesystemAdapter::class)])->public();
        $services->set('app.shared_storage', Filesystem::class)->args([inline_service(InMemoryFilesystemAdapter::class)])->public();

        $container->extension('phil_tenancy', [
            'store' => HeaderActiveTenantStore::class,
            'reachable_tenants' => HeaderReachableTenants::class,
            'request' => ['selector_route' => 'tenant_select', 'ignored_routes' => ['currencies']],
            ...$this->configuration,
        ]);
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('invoices', '/invoices')->controller([TenancyController::class, 'invoices']);
        $routes->add('currencies', '/currencies')->controller([TenancyController::class, 'currencies']);
        $routes->add('current', '/current')->controller([TenancyController::class, 'current']);
        $routes->add('optional_with_attribute', '/optional-with-attribute')->controller([TenancyController::class, 'optional'])->defaults(['tenant' => null]);
        $routes->add('optional', '/optional')->controller([TenancyController::class, 'optional']);
        $routes->add('tenant_select', '/tenant/select')->controller([TenancyController::class, 'select']);
        $routes->import('@PhilTenancyBundle/config/routes.php');
    }
}
