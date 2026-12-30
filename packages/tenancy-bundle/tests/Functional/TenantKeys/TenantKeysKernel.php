<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Functional\TenantKeys;

use Override;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;

/**
 * An application with Symfony's KeyManagement and its data key store, on SQLite: a tenant-scoped `Customer` and a
 * shared `Supplier`, each with encrypted columns. The entities are loaded as resources of the container, so that the
 * Doctrine bridge of KeyManagement registers their encrypted types.
 */
final class TenantKeysKernel extends Kernel
{
    use MicroKernelTrait;

    /**
     * @param array<string, mixed> $configuration laid over the `phil_tenancy` configuration
     * @param string|null          $directory     where the cache and the logs go: out of debug mode, a container is
     *                                            never refreshed, and must not outlive the test
     * @param bool                 $profiler      whether Symfony traces the services for its profiler, the encrypters
     *                                            and the data key store among them
     */
    public function __construct(string $environment = 'test', bool $debug = true, private readonly array $configuration = [], private readonly ?string $directory = null, private readonly bool $profiler = false)
    {
        parent::__construct($environment, $debug);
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

    private function directory(): string
    {
        return $this->directory ?? sys_get_temp_dir().'/phil-tenancy-bundle-test/tenant-keys/'.$this->fingerprint();
    }

    private function fingerprint(): string
    {
        return hash('xxh128', $this->environment.json_encode([$this->configuration, $this->profiler], \JSON_THROW_ON_ERROR));
    }

    /**
     * Beside the kernel, out of a `config/` directory, where the kernel would write its configuration reference.
     */
    private function getBundlesPath(): string
    {
        return __DIR__.'/bundles.php';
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
        ]);

        $container->extension('doctrine', [
            // A file shared by every kernel of the test, so that a kernel booted again reads what the first one wrote.
            'dbal' => ['url' => 'sqlite:///'.sys_get_temp_dir().'/phil-tenancy-bundle-test/tenant-keys.sqlite'],
            'orm' => [
                'mappings' => [
                    'TenantKeys' => [
                        'type' => 'attribute',
                        'is_bundle' => false,
                        'dir' => __DIR__.'/Entity',
                        'prefix' => 'Phil\TenancyBundle\Tests\Functional\TenantKeys\Entity',
                    ],
                ],
            ],
        ]);

        $container->extension('key_management', [
            'clients' => ['local' => 'sodium://?keys[k1]='.rtrim(strtr(base64_encode(str_repeat('k', 32)), '+/', '-_'), '=')],
            'store' => ['client' => 'local', 'key_id' => 'k1'],
        ]);

        $services = $container->services();
        $services->defaults()->autoconfigure();
        $services->load('Phil\TenancyBundle\Tests\Functional\TenantKeys\Entity\\', __DIR__.'/Entity');
        $services->set('logger', NullLogger::class);

        $container->extension('phil_tenancy', [
            ...$this->configuration,
        ]);
    }
}
