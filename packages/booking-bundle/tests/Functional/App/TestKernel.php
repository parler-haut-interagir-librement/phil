<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Functional\App;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\BookingBundle\Tests\Fixture\Away;
use Phil\BookingBundle\Tests\Fixture\RecordingDeposits;
use Phil\BookingBundle\Tests\Fixture\SignedIn;
use Phil\DevTools\Testing\Query\QueryCountingMiddleware;
use Phil\ReservationBundle\Domain\Model\BookableResource;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * An application that books appointments, on a SQLite file of the environment's own, its pages under /booking. In the
 * environment `test`, every optional bundle is there, and the clock stands still; in `alone`, none of them; `browser`
 * is `test` with the clock of the machine, framed by the page of another site.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public const string NOW = '2027-03-01 12:00:00 UTC';

    public const string RESOURCE = '0193a0c4-7f1e-7b55-9a8e-3c1d2e4f5a6b';

    public const string ALONE = 'alone';

    public const string BROWSER = 'browser';

    /** The site that frames the pages, for the browser. */
    public const string PARTNER = 'http://localhost:9199';

    public const string STRANGER = 'http://localhost:9200';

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
     * Creates the tables again from the mapping the bundles give to the ORM, and the resource the types take, open from
     * nine to five every day.
     */
    public function resetDatabase(): void
    {
        $entityManager = $this->getContainer()->get('doctrine.orm.entity_manager');
        \assert($entityManager instanceof EntityManagerInterface);
        $tool = new SchemaTool($entityManager);
        $tool->dropDatabase();
        $tool->createSchema($entityManager->getMetadataFactory()->getAllMetadata());

        $resource = BookableResource::create('Anne', 1, 'America/Toronto');
        $resource->openOn(array_fill(1, 7, [[540, 1_020]]));

        $entityManager->persist($resource);
        $entityManager->flush();
        // The configuration names it before it exists.
        $entityManager->getConnection()->executeStatement('UPDATE '.BookableResource::TABLE.' SET id = ?', [self::RESOURCE]);
        $entityManager->clear();
    }

    private function root(): string
    {
        return sys_get_temp_dir().'/phil-booking-bundle-test/'.hash('xxh128', __DIR__);
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        QueryCountingMiddleware::register($container);
        $container->extension('framework', [
            'secret' => 'a test secret that is long enough',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'router' => ['utf8' => true],
            'form' => true,
            'csrf_protection' => true,
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'default_locale' => 'en',
            'enabled_locales' => ['en', 'fr'],
            'set_locale_from_accept_language' => true,
            'translator' => ['fallbacks' => ['en']],
        ]);
        $container->extension('doctrine', ['dbal' => ['driver' => 'pdo_sqlite', 'path' => $this->root().'/booking-'.$this->environment.'.sqlite'], 'orm' => []]);
        $container->extension('twig', ['strict_variables' => true]);

        $services = $container->services();
        $services->set('logger', NullLogger::class);

        if (self::BROWSER !== $this->environment) {
            $services->set('clock', MockClock::class)->args([self::NOW])->public();
        }

        if (self::ALONE === $this->environment) {
            $container->extension('phil_booking', ['page' => ['types' => ['consultation' => []]], 'appointment_types' => ['consultation' => ['resource' => self::RESOURCE, 'durations' => [30]]]]);

            return;
        }

        $container->parameters()->set('env(BOOKING_PARTNER)', self::PARTNER);
        $container->extension('phil_analytics', ['sites' => ['shop' => ['origins' => ['https://shop.example'], 'dimensions' => ['reason' => ['other', 'unavailable'], 'by' => ['holder', 'organiser']], 'server_events' => ['appointment_cancelled']]]]);
        // A test fills a form at once.
        $container->extension('phil_spam_protection', ['timing' => ['minimum' => 0, 'maximum' => 600], 'proof_of_work' => 4]);
        $container->extension('phil_booking', [
            'packages' => true,
            'analytics_site' => 'shop',
            'away_periods' => Away::class,
            'page' => [
                'embed_origins' => ['%env(BOOKING_PARTNER)%'],
                'deposits' => RecordingDeposits::class,
                'holder' => SignedIn::class,
                'rate_limit' => ['limit' => 100],
                'types' => [
                    'consultation' => ['label' => 'Consultation', 'continue_url' => '/next'],
                    'coaching' => ['deposit' => '20.00'],
                    'intake' => ['form' => 'intake'],
                    'private' => ['private' => true],
                ],
            ],
            'appointment_types' => [
                'consultation' => ['resource' => self::RESOURCE, 'durations' => [30, 60], 'cancellation' => ['notice' => 1440, 'late_fee' => '25.00', 'no_show_fee' => '40.00']],
                'coaching' => ['resource' => self::RESOURCE, 'durations' => [60]],
                'intake' => ['resource' => self::RESOURCE, 'durations' => [30]],
                'private' => ['resource' => self::RESOURCE, 'durations' => [30]],
            ],
        ]);
        $services->set(Away::class)->public();
        $services->set(RecordingDeposits::class)->public();
        $services->set(SignedIn::class)->public();
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(\dirname(__DIR__, 3).'/config/routes.php')->prefix('/booking');
    }
}
