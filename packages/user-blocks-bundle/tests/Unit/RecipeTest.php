<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Tests\Unit;

use Phil\UserBlocksBundle\PhilUserBlocksBundle;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * The Flex recipe: it registers the bundle and writes a configuration the bundle accepts, the Doctrine store and the
 * purge every day.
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
        self::assertSame([PhilUserBlocksBundle::class => ['all']], $manifest['bundles']);
        self::assertSame(['config/' => '%CONFIG_DIR%/'], $manifest['copy-from-recipe']);
        self::assertDirectoryDoesNotExist(self::RECIPE.'/config/routes');
    }

    public function testTheRecipeShowsHowToTurnTheSettingsPageOn(): void
    {
        $lines = (string) file_get_contents(self::RECIPE.'/config/packages/phil_user_blocks.yaml');
        $config = Yaml::parse((string) preg_replace('/^    # (settings:|    enabled: true)$/m', '    $1', $lines));

        self::assertSame(['phil_user_blocks' => ['purge' => ['schedule' => ['enabled' => true]], 'settings' => ['enabled' => true]]], $config);
    }

    public function testTheBundleAcceptsTheConfigurationOfTheRecipe(): void
    {
        $config = Yaml::parseFile(self::RECIPE.'/config/packages/phil_user_blocks.yaml');

        self::assertSame(['phil_user_blocks' => ['purge' => ['schedule' => ['enabled' => true]]]], $config);

        $extension = new PhilUserBlocksBundle()->getContainerExtension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);
        $configuration = $extension->getConfiguration([], new ContainerBuilder());
        self::assertInstanceOf(ConfigurationInterface::class, $configuration);

        $processed = new Processor()->processConfiguration($configuration, [$config['phil_user_blocks']]);

        self::assertSame('doctrine', $processed['store']);
        self::assertIsArray($processed['purge']);
        self::assertSame(['schedule' => ['enabled' => true, 'every' => '1 day', 'time' => '04:00']], $processed['purge']);
    }
}
