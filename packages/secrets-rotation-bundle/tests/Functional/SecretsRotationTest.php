<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Tests\Functional;

use Override;
use Phil\SecretsRotationBundle\Application\KeyRings;
use Phil\SecretsRotationBundle\PhilSecretsRotationBundle;
use Phil\SecretsRotationBundle\Tests\Fixtures\RecordingLogger;
use Phil\SecretsRotationBundle\Tests\Fixtures\TemporaryDirectory;
use Phil\SecretsRotationBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * The bundle in an application: the commands from the console, the rings in files, KeyRings from the container.
 */
#[CoversClass(PhilSecretsRotationBundle::class)]
final class SecretsRotationTest extends TestCase
{
    private string $directory;

    private TestKernel $kernel;

    #[Override]
    protected function setUp(): void
    {
        if (!ContainerBuilder::willBeAvailable('symfony/event-dispatcher', EventDispatcher::class, ['symfony/dependency-injection'])) {
            self::markTestSkipped('The event dispatcher is installed for development only: no kernel can boot.');
        }

        $this->directory = sys_get_temp_dir().'/phil-secrets-rotation-bundle-'.bin2hex(random_bytes(6));
        $this->kernel = new TestKernel($this->directory);
        $this->kernel->boot();
    }

    #[Override]
    protected function tearDown(): void
    {
        // A test skipped before its kernel was made has nothing to clean.
        if (isset($this->kernel)) {
            $this->kernel->shutdown();
            TemporaryDirectory::remove($this->directory);
        }
    }

    public function testARotationFromTheConsoleReachesKeyRingsWithoutAKeyInTheLogs(): void
    {
        self::assertSame(Command::SUCCESS, $this->command('phil:secrets-rotation:advance')->execute(['--init' => true]));
        self::assertSame(0o600, fileperms($this->directory.'/rings/webhooks.json') & 0o777);
        self::assertSame(0o700, fileperms($this->directory.'/rings') & 0o777);

        $keyRings = $this->service(KeyRings::class);
        $first = $keyRings->current('webhooks');
        self::assertSame(32, \strlen($first));
        self::assertSame(43, \strlen($keyRings->current('remember-me')));

        $this->service(MockClock::class, 'clock')->modify('+91 days');
        $rotate = $this->command('phil:secrets-rotation:advance');
        self::assertSame(Command::SUCCESS, $rotate->execute(['secrets' => ['webhooks']]));
        self::assertSame("webhooks: created, staged, promoted; version 2 signs\n", $rotate->getDisplay());

        $materials = $keyRings->materials('webhooks');
        self::assertCount(2, $materials);
        self::assertSame($first, $materials[1]);

        $compromise = $this->command('phil:secrets-rotation:compromise');
        self::assertSame(Command::SUCCESS, $compromise->execute(['secrets' => ['webhooks'], '--whole-ring' => true, '--force' => true]));
        self::assertCount(1, $keyRings->materials('webhooks'));
        self::assertSame(Command::SUCCESS, $this->command('phil:secrets-rotation:status')->execute([]));

        $logged = $this->service(RecordingLogger::class, 'logger')->text();
        self::assertStringContainsString('Secret "webhooks" advanced: created, staged, promoted; version 2 signs', $logged);

        foreach ([$first, ...$materials] as $material) {
            self::assertStringNotContainsString($material, $logged);
            self::assertStringNotContainsString(bin2hex($material), $logged);
            self::assertStringNotContainsString(sodium_bin2base64($material, \SODIUM_BASE64_VARIANT_ORIGINAL), $logged);
        }

        self::assertTrue(new Application($this->kernel)->has('phil:secrets-rotation:rotate'));
    }

    private function command(string $name): CommandTester
    {
        return new CommandTester(new Application($this->kernel)->find($name));
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $class, string $id = ''): object
    {
        $container = $this->kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);
        $service = $container->get('' === $id ? $class : $id);
        self::assertInstanceOf($class, $service);

        return $service;
    }
}
