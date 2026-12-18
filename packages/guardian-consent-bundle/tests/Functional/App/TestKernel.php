<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Tests\Functional\App;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * A site as small as the consents need: FrameworkBundle with sessions, CSRF, the translator and Mailer on the null
 * transport, SecurityBundle with members in memory, TwigBundle, DoctrineBundle with the ORM on a SQLite file of the
 * kernel's own, and the bundle, whose pages live under `/guardian-consent`, on a clock the tests move.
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
        return $this->root().'/cache/'.$this->environment;
    }

    #[Override]
    public function getLogDir(): string
    {
        return $this->root().'/log';
    }

    public function root(): string
    {
        return sys_get_temp_dir().'/phil-guardian-consent-bundle-test/'.hash('xxh128', __DIR__);
    }

    /**
     * Empties the database, the tables made again from the ORM's schema.
     */
    public function resetDatabase(): void
    {
        $entities = $this->getContainer()->get('doctrine.orm.entity_manager');
        \assert($entities instanceof EntityManagerInterface);
        $tool = new SchemaTool($entities);
        $metadata = $entities->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
    }

    public function connection(): Connection
    {
        $connection = $this->getContainer()->get('doctrine.dbal.default_connection');
        \assert($connection instanceof Connection);

        return $connection;
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'a test secret that is long enough',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'router' => ['utf8' => true, 'default_uri' => 'https://example.org'],
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'csrf_protection' => true,
            'translator' => ['fallbacks' => ['en']],
            'default_locale' => 'en',
            'mailer' => ['dsn' => 'null://null'],
        ]);
        $container->extension('security', [
            'providers' => ['members' => ['memory' => ['users' => [
                'member-1' => ['password' => 'x', 'roles' => ['ROLE_USER']],
            ]]]],
            'firewalls' => ['main' => ['provider' => 'members', 'lazy' => true, 'http_basic' => true]],
            'access_control' => [
                ['path' => '^/guardian-consent/(request|handover)', 'roles' => 'ROLE_USER'],
            ],
        ]);
        $container->extension('twig', ['strict_variables' => true]);
        $container->extension('doctrine', [
            'dbal' => ['driver' => 'pdo_sqlite', 'path' => $this->root().'/consents.sqlite'],
            'orm' => [],
        ]);
        $container->extension('phil_guardian_consent', [
            'token_keys' => ['a key of the confirmation tokens, long enough'],
            'guardian_key' => 'a key of the guardians, long enough for the test',
            'features' => ['messages' => 'Private messages', 'public-profile' => 'Public profile'],
            'notice' => ['version' => '2026-01', 'url' => 'https://example.org/privacy'],
            'mailer' => ['from' => 'no-reply@example.org'],
        ]);

        $services = $container->services();
        $services->set('logger', NullLogger::class);
        $services->set('clock', MockClock::class)->args(['2026-06-01 10:00:00 UTC'])->public();
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(\dirname(__DIR__, 3).'/config/routes.php')->prefix('/guardian-consent');
    }
}
