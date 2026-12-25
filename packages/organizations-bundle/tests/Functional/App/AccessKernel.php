<?php

declare(strict_types=1);

namespace Phil\OrganizationsBundle\Tests\Functional\App;

use Override;
use Phil\AccessBundle\PhilAccessBundle;
use Phil\OrganizationsBundle\PhilOrganizationsBundle;
use Phil\OrganizationsBundle\Tests\Fixtures\Stage;
use Psr\EventDispatcher\EventDispatcherInterface as PsrEventDispatcherInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * The organizations in memory, with phil/access-bundle registered before them, after them or not at all.
 */
final class AccessKernel extends Kernel
{
    use MicroKernelTrait;

    /**
     * @param bool|null            $accessFirst whether phil/access-bundle is registered before the organizations, or after them; `null`, it is not
     * @param array<string, mixed> $access      the `access` key of the bundle's configuration
     */
    public function __construct(private readonly ?bool $accessFirst = null, private readonly array $access = [])
    {
        parent::__construct('test', true);
    }

    /**
     * @return array<class-string, array<string, bool>>
     */
    private function getBundlesDefinition(): array
    {
        $organizations = [PhilOrganizationsBundle::class => ['all' => true]];
        $access = null === $this->accessFirst ? [] : [PhilAccessBundle::class => ['all' => true]];

        return [FrameworkBundle::class => ['all' => true]] + (true === $this->accessFirst ? $access + $organizations : $organizations + $access);
    }

    #[Override]
    public function getProjectDir(): string
    {
        return __DIR__;
    }

    #[Override]
    public function getCacheDir(): string
    {
        return $this->base().'/cache';
    }

    #[Override]
    public function getShareDir(): string
    {
        return $this->base().'/share';
    }

    #[Override]
    public function getLogDir(): string
    {
        return $this->base().'/log';
    }

    private function base(): string
    {
        return sys_get_temp_dir().'/phil-organizations-bundle-test/'.hash('xxh128', __DIR__.serialize([$this->accessFirst, $this->access]));
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'a test secret of sixteen bytes',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
        ]);
        $container->extension('phil_organizations', [
            'store' => 'memory',
            'invitations' => ['hash_key' => Stage::KEY],
            'access' => $this->access,
        ]);

        if (null !== $this->accessFirst) {
            $container->extension('phil_access', ['store' => 'memory']);
        }

        $services = $container->services();
        $services->set('logger', NullLogger::class);
        // Installed on its own, the package has FrameworkBundle in development only, and the container takes the
        // dispatcher as absent, as in TestKernel.
        $services->set('event_dispatcher', EventDispatcher::class)->public()->tag('event_dispatcher.dispatcher', ['name' => 'event_dispatcher']);
        $services->alias(EventDispatcherInterface::class, 'event_dispatcher');
        $services->alias(PsrEventDispatcherInterface::class, 'event_dispatcher');
    }

    private function configureRoutes(): void
    {
    }
}
