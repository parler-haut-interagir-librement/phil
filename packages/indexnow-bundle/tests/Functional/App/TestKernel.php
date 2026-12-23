<?php

declare(strict_types=1);

namespace Phil\IndexnowBundle\Tests\Functional\App;

use Override;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * An application as small as IndexNow needs: FrameworkBundle, two sites — one with its key file at the root, one in a
 * folder — and an HTTP client that answers without leaving the machine.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public const string KEY = '0123456789abcdef0123456789abcdef';

    public const string FOLDER_KEY = 'folder-key-0042';

    #[Override]
    public function getProjectDir(): string
    {
        return __DIR__;
    }

    #[Override]
    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/phil-indexnow-bundle-test/'.hash('xxh128', __DIR__).'/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/phil-indexnow-bundle-test/'.hash('xxh128', __DIR__).'/log';
    }

    public function llms(): Response
    {
        return new Response('The text of the application.');
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
        ]);
        $container->parameters()->set('env(INDEXNOW_KEY)', self::KEY);
        $container->extension('phil_indexnow', [
            'sites' => [
                ['host' => 'example.org', 'key' => '%env(INDEXNOW_KEY)%'],
                ['host' => 'docs.example.org', 'key' => self::FOLDER_KEY, 'key_location' => 'https://docs.example.org/guide/'.self::FOLDER_KEY.'.txt'],
            ],
            'http_client' => 'test.indexnow_client',
        ]);

        $services = $container->services();
        $services->set('logger', NullLogger::class);
        $services->set('test.indexnow_client', MockHttpClient::class)->public();
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('@PhilIndexnowBundle/config/routes.php');
        $routes->import('@PhilIndexnowBundle/config/routes.php')->prefix('/guide')->namePrefix('guide_');
        // After the bundle's, as config/routes.yaml after config/routes/.
        $routes->add('llms', '/llms-full.txt')->controller(self::class.'::llms');
    }
}
