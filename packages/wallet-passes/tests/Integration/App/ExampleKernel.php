<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Tests\Integration\App;

use App\Controller\WalletController;
use App\Wallet\TicketRepository;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Override;
use Phil\WalletPasses\Apple\PassPackager;
use Phil\WalletPasses\Apple\PushSender;
use Phil\WalletPasses\Apple\UpdateNotifier;
use Phil\WalletPasses\Google\SaveLinks;
use Phil\WalletPasses\Google\WalletApi;
use Phil\WalletPasses\Tests\Unit\Fixture\Passes;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * An application that has the files `doc/symfony.md` shows, and nothing else.
 */
final class ExampleKernel extends Kernel
{
    use MicroKernelTrait;

    public function __construct(
        private readonly string $directory,
        private readonly ?string $databaseUrl = null,
    ) {
        parent::__construct('test', true);
    }

    public static function connect(string $url): Connection
    {
        return DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql'])->parse($url));
    }

    /**
     * @return iterable<FrameworkBundle>
     */
    #[Override]
    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
    }

    #[Override]
    public function getProjectDir(): string
    {
        return $this->directory;
    }

    #[Override]
    public function boot(): void
    {
        $images = $this->directory.'/assets/wallet';
        $files = new Filesystem();
        $files->dumpFile($images.'/icon.png', Passes::png());
        $files->dumpFile($images.'/icon@2x.png', Passes::png());

        parent::boot();
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->import(__DIR__.'/config/wallet.yaml');
        $container->extension('framework', ['test' => true, 'secret' => 'example', 'http_method_override' => false, 'handle_all_throwables' => true, 'php_errors' => ['log' => true]]);

        $services = $container->services()->defaults()->autowire()->public();
        $services->set(TicketRepository::class);
        $services->set('logger', NullLogger::class);
        $services->set(Connection::class)->factory([self::class, 'connect'])->args([$this->databaseUrl ?? 'mysql://nobody@127.0.0.1:1/none?serverVersion=8.4']);

        foreach ([PassPackager::class, PushSender::class, UpdateNotifier::class, WalletApi::class, SaveLinks::class] as $id) {
            $services->alias('test.'.$id, $id);
        }
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(WalletController::class, 'attribute');
    }
}
