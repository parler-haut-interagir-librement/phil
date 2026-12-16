<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Tests\Unit;

use Phil\TimezoneDisplayBundle\PhilTimezoneDisplayBundle;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * The Flex recipe: it registers the bundle, writes a configuration the bundle accepts, and mounts the answer to the
 * offer under /time-zone.
 */
#[CoversNothing]
final class RecipeTest extends TestCase
{
    private const string RECIPE = __DIR__.'/../../recipe/0.1';

    public function testTheRecipeRegistersTheBundle(): void
    {
        $manifest = json_decode((string) file_get_contents(self::RECIPE.'/manifest.json'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertIsArray($manifest);
        self::assertSame([PhilTimezoneDisplayBundle::class => ['all']], $manifest['bundles']);
        self::assertSame(['config/' => '%CONFIG_DIR%/'], $manifest['copy-from-recipe']);
    }

    public function testTheBundleAcceptsTheConfigurationOfTheRecipe(): void
    {
        $config = Yaml::parseFile(self::RECIPE.'/config/packages/phil_timezone_display.yaml');

        self::assertSame(['phil_timezone_display' => null], $config);

        $extension = new PhilTimezoneDisplayBundle()->getContainerExtension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);
        $configuration = $extension->getConfiguration([], new ContainerBuilder());
        self::assertInstanceOf(ConfigurationInterface::class, $configuration);

        $processed = new Processor()->processConfiguration($configuration, [$config['phil_timezone_display']]);

        self::assertSame('UTC', $processed['site_time_zone']);
        self::assertSame('doctrine', $processed['store']);
        self::assertSame(['enabled' => true], $processed['offer']);
    }

    public function testTheRoutesAreTheBundles(): void
    {
        self::assertSame(
            ['phil_timezone_display' => ['resource' => '@PhilTimezoneDisplayBundle/config/routes.php', 'prefix' => '/time-zone']],
            Yaml::parseFile(self::RECIPE.'/config/routes/phil_timezone_display.yaml'),
        );
        self::assertFileExists(__DIR__.'/../../config/routes.php');
    }
}
