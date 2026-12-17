<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Tests\Functional\App;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\OrganizationsBundle\Infrastructure\Memory\InMemoryOrganizationStore;
use Phil\VerificationMarks\VerificationMarks;
use Phil\VerificationMarksBundle\Tests\Unit\Fixture\StaticTxt;
use Psr\EventDispatcher\EventDispatcherInterface as PsrEventDispatcherInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * An application as small as the bundle needs: FrameworkBundle with sessions and CSRF protection, DoctrineBundle with
 * the ORM on a SQLite file of the kernel's own, SecurityBundle with members in memory who sign in by a form, Twig, the
 * DNS of the test, profiles at /{@id}, and the bundle with its pages under /verification. `verifier` grants marks and
 * speaks for `organization:o1`. The environment `integrations` adds phil/well-known-bundle, which serves the proof file
 * of this site, phil/organizations-bundle in memory, which names the organizations, and the application's own
 * `_marks.html.twig`.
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

    /**
     * Creates the tables again from the schema the ORM generates, which the bundle's listener completes.
     */
    public function resetDatabase(): void
    {
        $entityManager = $this->getContainer()->get('doctrine.orm.entity_manager');
        \assert($entityManager instanceof EntityManagerInterface);
        $connection = $entityManager->getConnection();

        foreach ($connection->createSchemaManager()->introspectTableNames() as $table) {
            $connection->executeStatement('DROP TABLE '.$table->toString());
        }

        foreach (new SchemaTool($entityManager)->getSchemaFromMetadata([])->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }
    }

    public function connection(): Connection
    {
        $connection = $this->getContainer()->get('doctrine.dbal.default_connection');
        \assert($connection instanceof Connection);

        return $connection;
    }

    public function marks(): VerificationMarks
    {
        $marks = $this->getContainer()->get(VerificationMarks::class);
        \assert($marks instanceof VerificationMarks);

        return $marks;
    }

    public function dns(): StaticTxt
    {
        $dns = $this->getContainer()->get('app.dns');
        \assert($dns instanceof StaticTxt);

        return $dns;
    }

    /**
     * The sign-in form; the firewall reads the post itself.
     */
    public function loginForm(): Response
    {
        return new Response('<form method="post"><input name="_username"><input name="_password"></form>');
    }

    public function profile(string $id): Response
    {
        return new Response('Profile of '.$id);
    }

    private function root(): string
    {
        return sys_get_temp_dir().'/phil-verification-marks-bundle-test/'.hash('xxh128', __DIR__);
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'a test secret that is long enough',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'router' => ['utf8' => true],
            'csrf_protection' => true,
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'default_locale' => 'en',
            'translator' => ['fallbacks' => ['en']],
        ]);
        $container->extension('doctrine', ['dbal' => ['driver' => 'pdo_sqlite', 'path' => $this->root().'/marks.sqlite'], 'orm' => []]);
        $container->extension('security', [
            'password_hashers' => [InMemoryUser::class => 'plaintext'],
            'providers' => ['members' => ['memory' => ['users' => [
                'ada' => ['password' => 'x', 'roles' => ['ROLE_USER']],
                'verifier' => ['password' => 'x', 'roles' => ['ROLE_USER']],
            ]]]],
            'firewalls' => ['main' => [
                'lazy' => true,
                'provider' => 'members',
                'form_login' => ['login_path' => 'login', 'check_path' => 'login', 'enable_csrf' => false],
            ]],
        ]);
        $integrations = 'integrations' === $this->environment;
        // The application's templates, which replace the bundle's under bundles/, in the environment integrations only.
        $container->extension('twig', ['strict_variables' => true, ...$integrations ? ['default_path' => __DIR__.'/integrations'] : []]);
        $container->extension('phil_verification_marks', [
            'verifiers' => ['verifier'],
            'spokespeople' => ['organization:o1' => ['verifier']],
            'profile' => ['route' => 'profile'],
            'dns' => ['resolver' => 'app.dns'],
            'well_known' => ['enabled' => $integrations, 'tokens' => ['0123456789abcdef0123456789abcdef']],
        ]);

        if ($integrations) {
            // A store of its own, without kernel.reset: the organizations last across the requests of a test.
            $container->extension('phil_organizations', ['store' => InMemoryOrganizationStore::class, 'invitations' => ['hash_key' => 'a-key-of-thirty-two-bytes-at-least-for-tests']]);
            $container->services()->set(InMemoryOrganizationStore::class)->public();
        }

        $services = $container->services();
        $services->set('app.dns', StaticTxt::class)->public();
        $services->set('logger', NullLogger::class);
        // An application requires FrameworkBundle, and with it the event dispatcher, in production; installed on its
        // own, the bundle has them in development only, which the container takes as absent.
        $services->set('event_dispatcher', EventDispatcher::class)->public()->tag('event_dispatcher.dispatcher', ['name' => 'event_dispatcher']);
        $services->alias(EventDispatcherInterface::class, 'event_dispatcher');
        $services->alias(PsrEventDispatcherInterface::class, 'event_dispatcher');
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(\dirname(__DIR__, 3).'/config/routes.php')->prefix('/verification');

        if ('integrations' === $this->environment) {
            $routes->import('@PhilWellKnownBundle/config/routes.php');
        }

        $routes->add('login', '/login')->controller('kernel::loginForm');
        $routes->add('profile', '/@{id}')->controller('kernel::profile');
    }
}
