<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Tests\Unit;

use Phil\OwnershipTransferBundle\PhilOwnershipTransferBundle;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * The Flex recipe: it registers the bundle, writes a configuration the bundle accepts with the hourly expiry, and
 * mounts the pages under /transfers.
 */
#[CoversNothing]
final class RecipeTest extends TestCase
{
    private const string RECIPE = __DIR__.'/../../recipe/0.1';

    public function testTheRecipeRegistersTheBundle(): void
    {
        $manifest = json_decode((string) file_get_contents(self::RECIPE.'/manifest.json'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertIsArray($manifest);
        self::assertSame([PhilOwnershipTransferBundle::class => ['all']], $manifest['bundles']);
        self::assertSame(['config/' => '%CONFIG_DIR%/'], $manifest['copy-from-recipe']);
    }

    public function testTheBundleAcceptsTheConfigurationOfTheRecipe(): void
    {
        $config = Yaml::parseFile(self::RECIPE.'/config/packages/phil_ownership_transfer.yaml');

        self::assertSame(['phil_ownership_transfer' => ['owners' => 'App\Ownership\OwnerRegistry', 'expire' => ['schedule' => ['enabled' => true]]]], $config);

        $extension = new PhilOwnershipTransferBundle()->getContainerExtension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);
        $configuration = $extension->getConfiguration([], new ContainerBuilder());
        self::assertInstanceOf(ConfigurationInterface::class, $configuration);

        $processed = new Processor()->processConfiguration($configuration, [$config['phil_ownership_transfer']]);

        self::assertSame('doctrine', $processed['store']);
        self::assertSame(['schedule' => ['enabled' => true, 'every' => '1 hour', 'time' => '00:00']], $processed['expire']);
    }

    public function testTheRoutesAreTheBundles(): void
    {
        self::assertSame(
            ['phil_ownership_transfer' => ['resource' => '@PhilOwnershipTransferBundle/config/routes.php', 'prefix' => '/transfers']],
            Yaml::parseFile(self::RECIPE.'/config/routes/phil_ownership_transfer.yaml'),
        );
        self::assertFileExists(__DIR__.'/../../config/routes.php');
    }
}
