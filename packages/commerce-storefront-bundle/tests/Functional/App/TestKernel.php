<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Functional\App;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\AccessLinks\Dbal\DbalInvitationStore;
use Phil\CommerceStorefrontBundle\Application\Contract\CustomerGroups;
use Phil\CommerceStorefrontBundle\Application\Message\SendClaimLink;
use Phil\DevTools\Testing\Query\QueryCountingMiddleware;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * An application as small as the storefront needs: the core of commerce with GST and QST on goods, the catalogue,
 * Security with two customers, Twig with twig/extra, the Live Components, Symfony Mailer on a null transport, and the
 * storefront under `/shop`, on one channel answering on `localhost`, with a test processor and two delivery methods.
 * Everything is kept in a SQLite file of the kernel's own, so that a request reads what an earlier one wrote.
 *
 * In the environment `async`, Messenger routes the claim links and every email to an in-memory transport, and the
 * claims name its bus: what a request leaves in the queue can be read.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public const string ASYNC = 'async';

    /** The environment of a store that also has phil/commerce-logistics-bundle. */
    public const string STOCKED = 'stocked';

    /** The environment of a store that also has phil/commerce-wholesale-bundle. */
    public const string WHOLESALE = 'wholesale';

    public function __construct(string $environment, bool $debug, private readonly ?string $databaseUrl = null)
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
        return $this->root().'/cache/'.$this->environment;
    }

    #[Override]
    public function getLogDir(): string
    {
        return $this->root().'/log';
    }

    /**
     * Creates the tables again, those of the entities and those of phil/access-links.
     */
    public function resetDatabase(): void
    {
        $entityManager = $this->getContainer()->get('test.entity_manager');
        \assert($entityManager instanceof EntityManagerInterface);
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
        $tool = new SchemaTool($entityManager);
        $tool->dropSchema($metadata);

        $connection = $entityManager->getConnection();
        $store = new DbalInvitationStore($connection);
        $schemaManager = $connection->createSchemaManager();

        foreach ([DbalInvitationStore::LINK_TABLE, DbalInvitationStore::INVITATION_TABLE] as $table) {
            if ($schemaManager->tablesExist([$table])) {
                $connection->executeStatement('DROP TABLE '.$table);
            }
        }

        $tool->createSchema($metadata);
        $this->createLinkTables($connection, $store);
        $entityManager->clear();
    }

    private function createLinkTables(Connection $connection, DbalInvitationStore $store): void
    {
        $schemaManager = $connection->createSchemaManager();
        $current = $schemaManager->introspectSchema();
        $wanted = $store->configureSchema($schemaManager->introspectSchema());

        foreach ($connection->getDatabasePlatform()->getAlterSchemaSQL($schemaManager->createComparator()->compareSchemas($current, $wanted)) as $sql) {
            $connection->executeStatement($sql);
        }
    }

    private function root(): string
    {
        return sys_get_temp_dir().'/phil-commerce-storefront-bundle-test/'.hash('xxh128', __DIR__.$this->databaseUrl);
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
            'default_locale' => 'en',
            'csrf_protection' => true,
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'translator' => ['fallbacks' => ['en']],
            'router' => ['utf8' => true],
            'mailer' => ['dsn' => 'null://null'],
        ]);

        if (self::ASYNC === $this->environment) {
            $container->extension('framework', ['messenger' => [
                'transports' => ['queue' => 'in-memory://'],
                'routing' => [SendClaimLink::class => 'queue', SendEmailMessage::class => 'queue'],
            ]]);
        }

        $container->extension('security', [
            'password_hashers' => [InMemoryUser::class => 'plaintext'],
            'providers' => ['customers' => ['memory' => ['users' => [
                'ada' => ['password' => 'ada', 'roles' => ['ROLE_USER']],
                'linus' => ['password' => 'linus', 'roles' => ['ROLE_USER']],
            ]]]],
            'firewalls' => ['main' => ['lazy' => true, 'provider' => 'customers', 'http_basic' => true]],
        ]);
        $container->extension('twig', ['strict_variables' => true]);
        $container->extension('twig_component', ['anonymous_template_directory' => 'components/', 'defaults' => []]);
        $container->extension('doctrine', ['dbal' => ['url' => $this->databaseUrl ?? 'sqlite:///'.$this->root().'/shop.sqlite'], 'orm' => []]);
        $container->extension('phil_commerce', ['tax_rates' => ['goods' => ['QC' => ['GST' => '5', 'QST' => '9.975'], 'ON' => ['HST' => '13']]]]);
        $container->extension('phil_commerce_catalog', []);
        $container->extension('phil_commerce_storefront', [
            // `withdrawn`, which no gateway answers for, is left out of the methods offered.
            'payment_methods' => ['redirect', 'inline', 'offline', 'failing', 'withdrawn'],
            'categories' => ['dice' => 'Dice'],
            'page_size' => 2,
            'max_quantity' => 10,
            'tax_zones' => ['CA-ON' => 'ON', 'CA' => 'QC'],
            'customer_accounts' => TestAccounts::class,
            'delivery_options' => TestDelivery::class,
            'cookie' => ['secure' => false],
            'login_route' => 'login',
            'claims' => [
                'enabled' => true,
                'page_url' => 'http://localhost/shop/claim',
                'key' => 'a claim key of at least thirty-two bytes',
                'from' => 'shop@example.com',
                'bus' => self::ASYNC === $this->environment ? 'messenger.bus.default' : null,
            ],
        ]);

        // Nothing the tests do is meant to be logged; the default logger would print it.
        $services = $container->services();
        $services->set('logger', NullLogger::class);
        $services->set(TestGateway::class)->autoconfigure()->public();
        $services->set(TestDelivery::class)->public();
        $services->set(TestAccounts::class)->public();
        $services->set(TestGroups::class);
        $services->alias(CustomerGroups::class, TestGroups::class);
        $services->alias('test.entity_manager', 'doctrine.orm.entity_manager')->public();
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(__DIR__.'/../../../config/routes.php')->prefix('/shop');
        $routes->import('@LiveComponentBundle/config/routes.php')->prefix('/_components');
        $routes->add('login', '/login');
    }
}
