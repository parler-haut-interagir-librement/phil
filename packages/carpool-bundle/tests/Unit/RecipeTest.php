<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Unit;

use Phil\CarpoolBundle\PhilCarpoolBundle;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * The Flex recipe: it registers the bundle, turns the daily purge on, 14 days after an event, and mounts the pages under
 * /carpool.
 */
#[CoversNothing]
final class RecipeTest extends TestCase
{
    private const string RECIPE = __DIR__.'/../../recipe/0.1';

    public function testTheRecipeRegistersTheBundle(): void
    {
        $manifest = json_decode((string) file_get_contents(self::RECIPE.'/manifest.json'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertIsArray($manifest);
        self::assertSame([PhilCarpoolBundle::class => ['all']], $manifest['bundles']);
        self::assertSame(['config/' => '%CONFIG_DIR%/'], $manifest['copy-from-recipe']);
    }

    public function testThePurgeIsOnFromTheInstallation(): void
    {
        $config = Yaml::parseFile(self::RECIPE.'/config/packages/phil_carpool.yaml');
        self::assertIsArray($config);
        $extension = new PhilCarpoolBundle()->getContainerExtension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);
        $configuration = $extension->getConfiguration([], new ContainerBuilder());
        self::assertInstanceOf(ConfigurationInterface::class, $configuration);

        $processed = new Processor()->processConfiguration($configuration, [$config['phil_carpool']]);

        self::assertEquals(['after_days' => 14, 'schedule' => ['enabled' => true, 'time' => '04:00']], $processed['purge']);
        self::assertSame(['currency' => 'CAD', 'rate_per_km' => '0.54'], $processed['cost_sharing']);
    }

    public function testTheRoutesAreTheBundles(): void
    {
        self::assertSame(
            ['phil_carpool' => ['resource' => '@PhilCarpoolBundle/config/routes.php', 'prefix' => '/carpool']],
            Yaml::parseFile(self::RECIPE.'/config/routes/phil_carpool.yaml'),
        );
        self::assertFileExists(__DIR__.'/../../config/routes.php');
    }
}
