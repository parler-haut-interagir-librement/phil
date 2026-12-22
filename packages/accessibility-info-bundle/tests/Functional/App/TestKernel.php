<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Tests\Functional\App;

use Override;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\KeyManagement\Test\InMemoryKms;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * An application as small as the bundle needs: FrameworkBundle, DoctrineBundle on SQLite, TwigBundle with the
 * translator, Symfony Security with an organiser and a reader signing in by HTTP Basic, a clock stopped on the day of
 * a disruption, and a KMS in memory that seals the access needs, or none when they are not collected.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public const string NOW = '2026-07-11T12:00:00-04:00';

    public function __construct(
        string $environment,
        bool $debug,
        private readonly bool $accessNeeds = true,
    ) {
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
        return $this->root().'/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return $this->root().'/log';
    }

    private function root(): string
    {
        return sys_get_temp_dir().'/phil-accessibility-info-bundle-test/'.hash('xxh128', __DIR__.($this->accessNeeds ? 'needs' : 'none'));
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'router' => ['utf8' => true],
            'default_locale' => 'en',
            'translator' => ['fallbacks' => ['en']],
        ]);

        $services = $container->services();
        $services->set('logger', NullLogger::class);
        $services->set('clock', MockClock::class)->args([self::NOW])->public();
        $services->set('app.kms', InMemoryKms::class)->args(['kms']);

        $container->extension('doctrine', [
            'dbal' => ['url' => 'sqlite:///%kernel.cache_dir%/accessibility-info.sqlite'],
            'orm' => [],
        ]);
        $container->extension('twig', ['strict_variables' => true, 'date' => ['timezone' => 'America/Toronto']]);
        $container->extension('security', [
            'password_hashers' => [InMemoryUser::class => 'plaintext'],
            'providers' => ['people' => ['memory' => ['users' => [
                'organizer' => ['password' => 'organizer', 'roles' => ['ROLE_ORGANIZER']],
                'reader' => ['password' => 'reader', 'roles' => ['ROLE_USER']],
            ]]]],
            'firewalls' => ['main' => ['http_basic' => null, 'provider' => 'people']],
        ]);

        $container->extension('phil_accessibility_info', [
            'organizer' => ['attribute' => 'ROLE_ORGANIZER'],
            'access_needs' => $this->accessNeeds ? ['kms' => 'app.kms', 'key_id' => 'needs'] : ['enabled' => false],
        ]);
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('@PhilAccessibilityInfoBundle/config/routes.php');
    }
}
