<?php

declare(strict_types=1);

namespace Phil\OutboxBundle\Tests\Unit\Integration\Mate;

use Override;
use Phil\OutboxBundle\Integration\Mate\OutboxCapabilities;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\AI\Mate\Discovery\Model\ToolDefinition;
use Symfony\AI\Mate\Discovery\ReflectionDiscoverer;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

#[CoversClass(OutboxCapabilities::class)]
final class OutboxCapabilitiesTest extends TestCase
{
    private const string PACKAGE = __DIR__.'/../../../..';

    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/phil-mate-'.bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    #[Override]
    protected function tearDown(): void
    {
        $files = glob($this->directory.'/*');

        foreach (false === $files ? [] : $files as $file) {
            unlink($file);
        }

        rmdir($this->directory);
    }

    public function testMateFindsTheToolsWhereComposerJsonPointsIt(): void
    {
        $composer = json_decode((string) file_get_contents(self::PACKAGE.'/composer.json'), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($composer);
        self::assertIsArray($composer['extra']);
        self::assertSame(['includes' => ['config/mate.php'], 'scan-dirs' => ['src/Integration/Mate']], $composer['extra']['ai-mate']);

        $names = array_map(static fn (ToolDefinition $tool): string => $tool->name, new ReflectionDiscoverer()->discover(self::PACKAGE, ['src/Integration/Mate'])->getTools());
        sort($names);

        self::assertSame(['phil-outbox-state'], $names);
    }

    public function testTheIncludeGivesTheToolsTheRootOfTheProject(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('mate.root_dir', '/project');
        new PhpFileLoader($container, new FileLocator(self::PACKAGE.'/config'))->load('mate.php');
        $container->compile(true);

        self::assertInstanceOf(OutboxCapabilities::class, $container->get(OutboxCapabilities::class));
        self::assertSame('/project', $container->getDefinition(OutboxCapabilities::class)->getArgument(0));
    }

    public function testAConsoleThatWritesNoJson(): void
    {
        file_put_contents($this->directory.'/console', "<?php echo 'Fatal'; exit(255);\n");

        self::assertSame(['error' => 'phil:outbox:dead:show wrote no JSON (exit code 255).'], new OutboxCapabilities($this->directory, 'console')->state());
    }

    public function testTheStateIsTheReportOfTheCommand(): void
    {
        self::assertSame(['cwd' => realpath($this->directory), 'argv' => ['phil:outbox:dead:show', '--format=json', '--no-interaction']], $this->echoingConsole()->state());
    }

    /**
     * A console that answers with the directory it runs in and its arguments.
     */
    private function echoingConsole(): OutboxCapabilities
    {
        file_put_contents($this->directory.'/console', "<?php echo json_encode(['cwd' => getcwd(), 'argv' => array_slice(\$argv, 1)]);\n");

        return new OutboxCapabilities($this->directory, 'console');
    }
}
