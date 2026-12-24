<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Functional;

use Override;
use Phil\UxKitBundle\Tests\Functional\App\PollsKernel;
use Phil\UxKitBundle\Tests\Functional\App\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Filesystem\Filesystem;
use Twig\Environment;

/**
 * An application starts with a bundle that calls recipes: which are missing is logged when the container is built, and
 * `phil_ux_kit()` names those of the subdirectory it installs them in.
 */
#[CoversNothing]
final class BundleRecipesTest extends TestCase
{
    private string $directory;

    /** @var ?callable */
    private $handler;

    #[Override]
    protected function setUp(): void
    {
        if (!class_exists(FrameworkBundle::class)) {
            self::markTestSkipped('FrameworkBundle is installed for development only: no kernel can boot.');
        }

        $this->handler = get_exception_handler();
        $this->directory = sys_get_temp_dir().'/phil-ux-kit-polls-'.bin2hex(random_bytes(6));
    }

    #[Override]
    protected function tearDown(): void
    {
        // The first kernel of the process that starts sets a handler, which PHPUnit wants back as it was.
        if (get_exception_handler() !== $this->handler) {
            restore_exception_handler();
        }

        if (isset($this->directory)) {
            new Filesystem()->remove($this->directory);
        }
    }

    public function testTheMissingRecipesAreLoggedOnceWhenTheContainerIsBuilt(): void
    {
        $command = 'php bin/console ux:install %s --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle';
        $warnings = $this->warnings(new PollsKernel($this->directory));

        self::assertCount(1, $warnings);
        self::assertSame('- button, called by acme/polls-bundle: '.\sprintf($command, 'button')."\n- skip-link, called by acme/polls-bundle: ".\sprintf($command, 'skip-link'), $warnings[0]);
        self::assertSame([], $this->warnings(new PollsKernel($this->directory)));
    }

    public function testARecipeInstalledInTheSubdirectoryOfTheToolkitIsNotMissing(): void
    {
        $warnings = $this->warnings(new PollsKernel($this->directory, [], 'ui'));

        self::assertCount(1, $warnings);
        self::assertStringNotContainsString('- button', $warnings[0]);
        self::assertStringContainsString('- skip-link', $warnings[0]);
    }

    public function testNothingIsLoggedWhenTheCheckIsOff(): void
    {
        self::assertSame([], $this->warnings(new PollsKernel($this->directory, ['recipes' => ['check' => false]])));
    }

    public function testATemplateCallsTheRecipeOfTheSubdirectoryWithoutTheToolkit(): void
    {
        $kernel = new PollsKernel($this->directory, ['components' => ['subdirectory' => 'ui']]);
        $kernel->boot();

        $tests = $kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $tests);
        $twig = $tests->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        self::assertSame('<button data-copy="ui">Vote</button>', trim($twig->createTemplate("{% component (phil_ux_kit('Button')) %}{% block content %}Vote{% endblock %}{% endcomponent %}")->render()));

        $kernel->shutdown();
    }

    /**
     * @return list<string> the missing recipes of each warning logged while the kernel starts
     */
    private function warnings(PollsKernel $kernel): array
    {
        $kernel->boot();
        $logger = $kernel->getContainer()->get('logger');
        self::assertInstanceOf(RecordingLogger::class, $logger);
        $warnings = [];

        foreach ($logger->records as [$level, $message, $context]) {
            if ('warning' === $level && str_contains($message, 'UX kit')) {
                self::assertIsString($context['recipes'] ?? null);
                $warnings[] = $context['recipes'];
            }
        }

        $kernel->shutdown();

        return $warnings;
    }
}
