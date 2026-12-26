<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Tests\Unit;

use Phil\CuratedListsBundle\PhilCuratedListsBundle;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * The Flex recipe: it registers the bundle and writes a configuration the bundle accepts, the Doctrine store, and open
 * lists closed to all but their curators until the application opens them.
 */
#[CoversNothing]
final class RecipeTest extends TestCase
{
    private const string RECIPE = __DIR__.'/../../recipe/0.1';

    public function testTheRecipeRegistersTheBundle(): void
    {
        $manifest = json_decode((string) file_get_contents(self::RECIPE.'/manifest.json'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertIsArray($manifest);
        self::assertSame(['bundles', 'copy-from-recipe'], array_keys($manifest));
        self::assertSame([PhilCuratedListsBundle::class => ['all']], $manifest['bundles']);
        self::assertSame(['config/' => '%CONFIG_DIR%/'], $manifest['copy-from-recipe']);
        self::assertDirectoryDoesNotExist(self::RECIPE.'/config/routes');
    }

    public function testTheBundleAcceptsTheConfigurationOfTheRecipe(): void
    {
        $config = Yaml::parseFile(self::RECIPE.'/config/packages/phil_curated_lists.yaml');

        self::assertSame(['phil_curated_lists' => ['contribution' => ['policy' => 'curators_only']]], $config);

        $extension = new PhilCuratedListsBundle()->getContainerExtension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);
        $configuration = $extension->getConfiguration([], new ContainerBuilder());
        self::assertInstanceOf(ConfigurationInterface::class, $configuration);

        $processed = new Processor()->processConfiguration($configuration, [$config['phil_curated_lists']]);

        self::assertSame('doctrine', $processed['store']);
        self::assertSame(['policy' => 'curators_only', 'privilege' => null, 'service' => null], $processed['contribution']);
    }
}
