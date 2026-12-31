<?php

declare(strict_types=1);

namespace Phil\MigrationBundle\Tests\Functional;

use Override;
use Phil\MigrationBundle\PhilMigrationBundle;
use Phil\MigrationBundle\Tests\Functional\App\BrokenMigrations\Version20261104001100;
use Phil\MigrationBundle\Tests\Functional\App\RecordingPublisher;
use Phil\MigrationBundle\Tests\Functional\App\RecordingTransport;
use Phil\MigrationBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

#[CoversClass(PhilMigrationBundle::class)]
final class MigrationBundleTest extends KernelTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    public function testADryRunAnnouncesNothing(): void
    {
        self::assertSame([], $this->migrate(['--dry-run' => true]));
    }

    public function testOneRunIsAnnouncedOnceAndEachNoteOnce(): void
    {
        self::assertSame([
            ['discord_alice', "# Nouvelle version\n\n* Nouveau calendrier.\n* Mise à jour des librairies.\n* Migrations en service."],
            ['discord_news', "# Le calendrier\nTous les événements.\nPour voir la nouvelle https://example.com/calendrier"],
        ], $this->migrate());
    }

    public function testTheAnnouncementsDoNotGoThroughTheDefaultBus(): void
    {
        $this->runMigrations(['environment' => TestKernel::CHATTER]);

        $transport = $this->service(RecordingTransport::class);
        self::assertInstanceOf(RecordingTransport::class, $transport);

        self::assertSame([
            ['discord_alice', "# Nouvelle version\n\n* Nouveau calendrier.\n* Mise à jour des librairies.\n* Migrations en service."],
            ['discord_news', "# Le calendrier\nTous les événements.\nPour voir la nouvelle https://example.com/calendrier"],
        ], $transport->sent);
    }

    public function testAFailedDeploymentIsAnnouncedWithTheOneThatSucceeds(): void
    {
        $database = tempnam(sys_get_temp_dir(), 'phil-migration-bundle-');
        self::assertIsString($database);
        $_ENV['BROKEN_DATABASE'] = $database;
        $broken = ['environment' => TestKernel::BROKEN];

        try {
            Version20261104001100::$broken = true;
            self::assertSame([], $this->migrate(['--allow-no-migration' => true], $broken, 1));

            // The deployment is tried again by another process: another kernel, another connection.
            self::ensureKernelShutdown();
            Version20261104001100::$broken = false;
            self::assertSame([['discord_alice', "# Nouvelle version\n\n* Gardée.\n* Réparée."]], $this->migrate([], $broken));

            self::ensureKernelShutdown();
            self::assertSame([], $this->migrate(['--allow-no-migration' => true], $broken));
        } finally {
            Version20261104001100::$broken = false;
            unset($_ENV['BROKEN_DATABASE']);
            unlink($database);
        }
    }

    /**
     * What the publisher was given while the migrations ran.
     *
     * @param array<string, bool>         $options
     * @param array{environment?: string} $kernel
     *
     * @return list<array{string, string}>
     */
    private function migrate(array $options = [], array $kernel = [], int $status = 0): array
    {
        $this->runMigrations($kernel, $options, $status);
        $publisher = $this->service(RecordingPublisher::class);
        self::assertInstanceOf(RecordingPublisher::class, $publisher);

        return $publisher->published;
    }

    /**
     * @param array{environment?: string} $kernel
     * @param array<string, bool>         $options
     */
    private function runMigrations(array $kernel, array $options = [], int $status = 0): void
    {
        $application = new Application(self::bootKernel($kernel));
        $application->setAutoExit(false);

        $output = new BufferedOutput();

        self::assertSame($status, $application->run(new ArrayInput(['command' => 'doctrine:migrations:migrate', '--no-interaction' => true, ...$options]), $output), $output->fetch());
    }

    private function service(string $id): object
    {
        $service = self::getContainer()->get($id);
        self::assertIsObject($service);

        return $service;
    }
}
