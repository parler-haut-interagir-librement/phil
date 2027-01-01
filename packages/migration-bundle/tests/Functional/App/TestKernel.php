<?php

declare(strict_types=1);

namespace Phil\MigrationBundle\Tests\Functional\App;

use Override;
use Phil\Migration\Publisher;
use Phil\MigrationBundle\Tests\Functional\App\ServiceMigrations\Version20261104000200;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;

/**
 * An application as small as the bundle needs: FrameworkBundle with a chatter, DBAL on SQLite in memory, the
 * migrations of `Migrations/`, two channels, and a publisher that keeps what it is given instead of the chatter. In the
 * environment `CHATTER`, the bundle's own publisher sends, beside a default bus that refuses every message.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public const string CHATTER = 'chatter';

    /**
     * The environment whose migrations are those of `BrokenMigrations/`, on the SQLite file `BROKEN_DATABASE` names.
     */
    public const string BROKEN = 'broken';

    #[Override]
    public function getProjectDir(): string
    {
        return __DIR__;
    }

    #[Override]
    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/phil-migration-bundle-test/'.hash('xxh128', __DIR__).'/cache/'.$this->environment;
    }

    #[Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/phil-migration-bundle-test/'.hash('xxh128', __DIR__).'/log';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'default_locale' => 'fr',
            'notifier' => ['chatter_transports' => ['discord_alice' => 'recording://default', 'discord_news' => 'recording://default']],
        ]);
        $container->extension('doctrine', ['dbal' => self::BROKEN === $this->environment ? ['driver' => 'pdo_sqlite', 'path' => '%env(BROKEN_DATABASE)%'] : ['url' => 'sqlite:///:memory:']]);
        $container->extension('doctrine_migrations', [
            'migrations_paths' => self::BROKEN === $this->environment
                ? [__NAMESPACE__.'\BrokenMigrations' => '%kernel.project_dir%/BrokenMigrations']
                : [__NAMESPACE__.'\Migrations' => '%kernel.project_dir%/Migrations'],
            'enable_service_migrations' => true,
        ]);
        $container->extension('phil_migration', ['channels' => [
            'discord_alice' => ['title' => '# Nouvelle version{counter}', 'continued' => '## Suite{counter}'],
            'news' => ['transport' => 'discord_news', 'content' => 'news', 'heading' => '# {title}', 'link' => 'Pour voir la nouvelle {url}'],
        ]]);

        if (self::BROKEN !== $this->environment) {
            $container->services()->set(Version20261104000200::class)->autoconfigure();
        }

        $container->services()->set(RecordingTransport::class)->public()->tag('chatter.transport_factory');
        $container->services()->set('logger', NullLogger::class);

        if (self::CHATTER === $this->environment) {
            $container->services()->set(LostTransactionMiddleware::class);
            $container->extension('framework', ['messenger' => ['buses' => ['messenger.bus.default' => ['middleware' => [LostTransactionMiddleware::class]]]]]);

            return;
        }

        $container->services()->set(RecordingPublisher::class)->public();
        $container->services()->alias(Publisher::class, RecordingPublisher::class);
    }
}
