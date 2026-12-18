<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Tests\Unit\Integration\Mate;

use Override;
use Phil\SecretsRotationBundle\Integration\Mate\SecretsRotationCapabilities;
use Phil\SecretsRotationBundle\Tests\Fixtures\TemporaryDirectory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\AI\Mate\Discovery\Model\ToolDefinition;
use Symfony\AI\Mate\Discovery\ReflectionDiscoverer;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

#[CoversClass(SecretsRotationCapabilities::class)]
final class SecretsRotationCapabilitiesTest extends TestCase
{
    private const string PACKAGE = __DIR__.'/../../../..';

    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/phil-secrets-mate-'.bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    #[Override]
    protected function tearDown(): void
    {
        TemporaryDirectory::remove($this->directory);
    }

    public function testMateFindsTheToolWhereComposerJsonPointsIt(): void
    {
        $composer = json_decode((string) file_get_contents(self::PACKAGE.'/composer.json'), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($composer);
        self::assertIsArray($composer['extra']);
        self::assertSame(['includes' => ['config/mate.php'], 'scan-dirs' => ['src/Integration/Mate']], $composer['extra']['ai-mate']);

        $tools = new ReflectionDiscoverer()->discover(self::PACKAGE, ['src/Integration/Mate'])->getTools();

        self::assertSame(['phil-secrets-rotation-status'], array_values(array_map(static fn (ToolDefinition $tool): string => $tool->name, $tools)));
    }

    public function testTheIncludeGivesTheToolTheRootOfTheProject(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('mate.root_dir', '/project');
        new PhpFileLoader($container, new FileLocator(self::PACKAGE.'/config'))->load('mate.php');
        $container->compile(true);

        self::assertInstanceOf(SecretsRotationCapabilities::class, $container->get(SecretsRotationCapabilities::class));
        self::assertSame('/project', $container->getDefinition(SecretsRotationCapabilities::class)->getArgument(0));
    }

    public function testTheStateOfTheRingsHoldsNoKey(): void
    {
        $materials = $this->directory.'/materials';

        $status = new SecretsRotationCapabilities($this->directory, \dirname(__DIR__, 3).'/Fixtures/mate-console.php')->status();

        self::assertIsArray($status['secrets']);
        self::assertSame(['cookies', 'payments', 'tested'], array_column($status['secrets'], 'secret'));
        self::assertSame([1, 2, 0], array_column($status['secrets'], 'keys'));
        self::assertSame([0, 1, 0], array_column($status['secrets'], 'compromised_keys'));
        self::assertFalse($status['overdue']);
        $answer = json_encode($status, \JSON_THROW_ON_ERROR);
        $keys = array_filter(explode("\n", (string) file_get_contents($materials)), static fn (string $line): bool => '' !== $line);
        self::assertCount(3, $keys);

        foreach ($keys as $hex) {
            foreach ([$hex, (string) hex2bin($hex), base64_encode((string) hex2bin($hex)), sodium_bin2base64((string) hex2bin($hex), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING)] as $form) {
                self::assertStringNotContainsString($form, $answer);
            }
        }
    }

    public function testAConsoleThatWritesNoJson(): void
    {
        file_put_contents($this->directory.'/console', "<?php echo 'Fatal'; exit(255);\n");

        self::assertSame(['error' => 'phil:secrets-rotation:status wrote no JSON (exit code 255).'], new SecretsRotationCapabilities($this->directory, 'console')->status());
    }

    public function testTheConsoleRunsInTheRootWithItsArguments(): void
    {
        file_put_contents($this->directory.'/console', "<?php echo json_encode(['cwd' => getcwd(), 'argv' => array_slice(\$argv, 1)]);\n");

        self::assertSame(
            ['cwd' => realpath($this->directory), 'argv' => ['phil:secrets-rotation:status', '--format=json', '--no-interaction']],
            new SecretsRotationCapabilities($this->directory, 'console')->status(),
        );
    }
}
