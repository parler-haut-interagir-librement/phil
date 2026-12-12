<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Tests\Unit;

use Phil\ContentTransferBundle\PhilContentTransferBundle;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * The Flex recipe: it registers the bundle and writes a configuration the bundle accepts, the import on and the export
 * off, without routes: the export is mounted by hand when it is enabled.
 */
#[CoversNothing]
final class RecipeTest extends TestCase
{
    private const string RECIPE = __DIR__.'/../../recipe/0.1';

    public function testTheRecipeRegistersTheBundle(): void
    {
        $manifest = json_decode((string) file_get_contents(self::RECIPE.'/manifest.json'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertIsArray($manifest);
        self::assertSame([PhilContentTransferBundle::class => ['all']], $manifest['bundles']);
        self::assertSame(['config/' => '%CONFIG_DIR%/'], $manifest['copy-from-recipe']);
        self::assertDirectoryDoesNotExist(self::RECIPE.'/config/routes');
    }

    public function testTheBundleAcceptsTheConfigurationOfTheRecipe(): void
    {
        $config = Yaml::parseFile(self::RECIPE.'/config/packages/phil_content_transfer.yaml');

        self::assertSame(['phil_content_transfer' => ['import' => ['target' => 'App\Transfer\TargetSite', 'sources' => []]]], $config);

        $extension = new PhilContentTransferBundle()->getContainerExtension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);
        $configuration = $extension->getConfiguration([], new ContainerBuilder());
        self::assertInstanceOf(ConfigurationInterface::class, $configuration);

        $processed = new Processor()->processConfiguration($configuration, [$config['phil_content_transfer']]);

        self::assertSame('doctrine', $processed['store']);
        self::assertIsArray($processed['import']);
        self::assertTrue($processed['import']['enabled']);
        self::assertIsArray($processed['export']);
        self::assertFalse($processed['export']['enabled']);
    }
}
