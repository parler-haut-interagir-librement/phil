<?php

declare(strict_types=1);

namespace Phil\EasyReadBundle\Tests\Unit;

use Phil\EasyReadBundle\PhilEasyReadBundle;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * The Flex recipe: it registers the bundle and writes a configuration the bundle accepts, one approval of readers and
 * the French and English locales.
 */
#[CoversNothing]
final class RecipeTest extends TestCase
{
    private const string RECIPE = __DIR__.'/../../recipe/0.1';

    public function testTheRecipeRegistersTheBundle(): void
    {
        $manifest = json_decode((string) file_get_contents(self::RECIPE.'/manifest.json'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertSame([
            'bundles' => [PhilEasyReadBundle::class => ['all']],
            'copy-from-recipe' => ['config/' => '%CONFIG_DIR%/'],
        ], $manifest);
        self::assertDirectoryDoesNotExist(self::RECIPE.'/config/routes');
    }

    public function testTheBundleAcceptsTheConfigurationOfTheRecipe(): void
    {
        $config = Yaml::parseFile(self::RECIPE.'/config/packages/phil_easy_read.yaml');

        self::assertSame(['phil_easy_read' => ['locales' => ['fr', 'en']]], $config);

        $extension = new PhilEasyReadBundle()->getContainerExtension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);
        $configuration = $extension->getConfiguration([], new ContainerBuilder());
        self::assertInstanceOf(ConfigurationInterface::class, $configuration);

        $processed = new Processor()->processConfiguration($configuration, [$config['phil_easy_read']]);

        self::assertSame('doctrine', $processed['store']);
        self::assertSame(1, $processed['panel_approvals']);
        self::assertSame(['fr', 'en'], $processed['locales']);
        self::assertIsArray($processed['rules']);
        self::assertFalse($processed['rules']['passive_voice']);
    }
}
